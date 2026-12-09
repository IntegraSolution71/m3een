<?php

namespace Tests\Feature\Courses;

use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Courses\Video\BunnyStreamProvider;
use App\Modules\Courses\Video\VideoProvider;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Lesson video on Bunny Stream: upload tickets, signed playback links,
 * and the signed processing webhook.
 */
class VideoTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private function useBunny(): void
    {
        config([
            'm3een.video.provider' => 'bunny',
            'm3een.video.bunny.library_id' => '12345',
            'm3een.video.bunny.api_key' => 'api-key',
            'm3een.video.bunny.token_key' => 'token-key',
            'm3een.video.bunny.webhook_key' => 'read-only-key',
        ]);
        $this->app->forgetInstance(VideoProvider::class);
    }

    private function videoLesson($tenant, $course): Lesson
    {
        return $this->inTenant($tenant, function () use ($course) {
            $section = $course->sections()->firstOrFail();

            return Lesson::query()->create([
                'course_id' => $course->id, 'section_id' => $section->id, 'title' => 'فيديو', 'type' => 'video', 'position' => 9,
            ]);
        });
    }

    public function test_starting_an_upload_creates_the_video_at_bunny_and_signs_a_tus_ticket(): void
    {
        $this->useBunny();
        $this->freezeSecond();
        Http::fake(['video.bunnycdn.com/library/12345/videos' => Http::response(['guid' => 'abc-guid'])]);

        $a = $this->academy('alpha');
        $course = $this->course($a);
        $lesson = $this->videoLesson($a, $course);

        $response = $this->actingAs($this->ownerOf($a))
            ->postJson($this->host($a, "/manage/courses/{$course->id}/lessons/{$lesson->id}/video"), ['title' => 'Intro'])
            ->assertCreated();

        $expires = now()->addSeconds(6 * 3600)->getTimestamp();
        $response->assertJsonPath('upload.endpoint', 'https://video.bunnycdn.com/tusupload')
            ->assertJsonPath('upload.headers.VideoId', 'abc-guid')
            ->assertJsonPath('upload.headers.LibraryId', '12345')
            ->assertJsonPath('upload.headers.AuthorizationExpire', (string) $expires)
            ->assertJsonPath('upload.headers.AuthorizationSignature', hash('sha256', '12345'.'api-key'.$expires.'abc-guid'));
        $this->assertStringNotContainsString('api-key', $response->getContent(), 'The API key never reaches the browser.');

        Http::assertSent(fn ($request) => $request->hasHeader('AccessKey', 'api-key') && $request['title'] === 'Intro');

        $asset = $this->inTenant($a, fn () => MediaAsset::query()->sole());
        $this->assertSame('uploading', $asset->status);
        $this->assertSame($asset->id, $this->inTenant($a, fn () => Lesson::query()->findOrFail($lesson->id)->media_asset_id));
    }

    public function test_a_teacher_without_the_course_cannot_start_an_upload(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $lesson = $this->videoLesson($a, $course);

        $this->actingAs($this->member($a, 'teacher'))
            ->postJson($this->host($a, "/manage/courses/{$course->id}/lessons/{$lesson->id}/video"))
            ->assertForbidden();
    }

    public function test_playback_links_are_signed_per_view_with_the_token_key(): void
    {
        $this->useBunny();
        $this->freezeSecond();
        $provider = app(VideoProvider::class);
        $this->assertInstanceOf(BunnyStreamProvider::class, $provider);

        $asset = new MediaAsset(['provider_library_id' => '12345', 'provider_asset_id' => 'abc-guid', 'status' => 'ready']);
        $url = $provider->playbackUrl($asset, 3600);
        $expires = now()->addHour()->getTimestamp();

        $this->assertStringStartsWith('https://player.mediadelivery.net/embed/12345/abc-guid?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame((string) $expires, $query['expires']);
        $this->assertSame(hash('sha256', 'token-key'.'abc-guid'.$expires), $query['token']);
    }

    public function test_only_people_who_may_open_the_lesson_get_a_playback_link(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $lesson = $this->videoLesson($a, $course);
        $this->inTenant($a, function () use ($lesson) {
            $asset = MediaAsset::query()->create([
                'provider' => 'fake', 'provider_library_id' => 'fake', 'provider_asset_id' => 'vid-1', 'title' => 'v', 'status' => 'ready',
            ]);
            Lesson::query()->whereKey($lesson->id)->update(['media_asset_id' => $asset->id, 'status' => 'published']);
        });
        $student = $this->member($a, 'student');

        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))->assertForbidden();

        $this->enroll($a, $course, $student);
        $this->get($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.video.embed_url', fn ($url) => str_contains($url, '/vid-1?token=')));
    }

    public function test_the_webhook_with_a_valid_signature_marks_the_video_ready_in_its_own_academy(): void
    {
        $this->useBunny();
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $assetA = $this->inTenant($a, fn () => MediaAsset::query()->create([
            'provider' => 'bunny', 'provider_library_id' => '12345', 'provider_asset_id' => 'guid-a', 'title' => 'a', 'status' => 'uploading',
        ]));
        $assetB = $this->inTenant($b, fn () => MediaAsset::query()->create([
            'provider' => 'bunny', 'provider_library_id' => '12345', 'provider_asset_id' => 'guid-b', 'title' => 'b', 'status' => 'uploading',
        ]));

        $body = json_encode(['VideoLibraryId' => 12345, 'VideoGuid' => 'guid-a', 'Status' => 3, 'EventId' => 'e1', 'IsLiveStreamWebhook' => false]);
        $headers = [
            'X-BunnyStream-Signature-Version' => 'v1',
            'X-BunnyStream-Signature-Algorithm' => 'hmac-sha256',
            'X-BunnyStream-Signature' => hash_hmac('sha256', $body, 'read-only-key'),
            'Content-Type' => 'application/json',
        ];

        $this->call('POST', $this->central('/webhooks/video'), [], [], [], $this->serverHeaders($headers), $body)->assertNoContent();

        $this->assertSame('ready', $this->inTenant($a, fn () => MediaAsset::query()->findOrFail($assetA->id)->status));
        $this->assertSame('uploading', $this->inTenant($b, fn () => MediaAsset::query()->findOrFail($assetB->id)->status));

        // Replaying the same event is harmless.
        $this->call('POST', $this->central('/webhooks/video'), [], [], [], $this->serverHeaders($headers), $body)->assertNoContent();
        $this->assertSame('ready', $this->inTenant($a, fn () => MediaAsset::query()->findOrFail($assetA->id)->status));
    }

    public function test_the_webhook_refuses_a_bad_signature(): void
    {
        $this->useBunny();
        $a = $this->academy('alpha');
        $asset = $this->inTenant($a, fn () => MediaAsset::query()->create([
            'provider' => 'bunny', 'provider_library_id' => '12345', 'provider_asset_id' => 'guid-a', 'title' => 'a', 'status' => 'uploading',
        ]));
        $body = json_encode(['VideoLibraryId' => 12345, 'VideoGuid' => 'guid-a', 'Status' => 5]);

        $this->call('POST', $this->central('/webhooks/video'), [], [], [], $this->serverHeaders([
            'X-BunnyStream-Signature-Version' => 'v1',
            'X-BunnyStream-Signature-Algorithm' => 'hmac-sha256',
            'X-BunnyStream-Signature' => hash_hmac('sha256', $body, 'wrong-key'),
        ]), $body)->assertUnauthorized();

        $this->assertSame('uploading', $this->inTenant($a, fn () => MediaAsset::query()->findOrFail($asset->id)->status));
    }

    /** @param array<string, string> $headers */
    private function serverHeaders(array $headers): array
    {
        $server = [];
        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key] = $value;
        }

        return $server;
    }
}
