<?php

namespace Tests\Feature\Ai;

use App\Models\User;
use App\Modules\Ai\Data\AiReply;
use App\Modules\Ai\Features\LessonTranscripts;
use App\Modules\Ai\Models\AiRequest;
use App\Modules\Ai\Providers\AiProvider;
use App\Modules\Ai\Providers\FakeAiProvider;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Courses\Models\MediaAsset;
use App\Modules\Courses\Video\VideoProvider;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Lesson transcripts (from the video provider's captions, or typed in) and
 * AI summaries that stay drafts until staff publish them.
 */
class AiLessonTranscriptsTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $owner;

    private Course $course;

    private Lesson $lesson;

    private MediaAsset $asset;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->academy('alpha');
        $this->owner = $this->ownerOf($this->a);
        $this->course = $this->course($this->a, ['title' => 'Biology'], lessons: 1);
        $this->inTenant($this->a, function () {
            $this->asset = MediaAsset::query()->create([
                'provider' => 'fake', 'provider_asset_id' => 'guid-a', 'title' => 'v', 'status' => 'ready', 'duration_seconds' => 150,
            ]);
            $this->lesson = Lesson::query()->where('course_id', $this->course->id)->sole();
            $this->lesson->forceFill(['type' => 'video', 'media_asset_id' => $this->asset->id, 'body' => null])->save();
        });
    }

    public function test_transcription_charges_credits_and_the_webhook_fills_the_transcript(): void
    {
        $this->actingAs($this->owner)->post($this->lessonUrl('/transcript/request'), ['language' => 'ar'])
            ->assertSessionHas('status', 'ai-unavailable-turned_off');

        $this->turnOn();
        $this->get($this->lessonUrl(''))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('ai.can_transcribe', true)
            // 150 seconds = 3 started minutes x 10 credits.
            ->where('ai.transcribe_credits', 30));

        $this->post($this->lessonUrl('/transcript/request'), ['language' => 'ar'])->assertSessionHas('status', 'transcript-requested');
        $this->inTenant($this->a, function () {
            $this->assertSame('requested', $this->lesson->fresh()->transcript_status);
            $log = AiRequest::query()->sole();
            $this->assertSame('transcription', $log->feature);
            $this->assertEquals(30, $log->credits);
        });

        // A second click while it runs does not charge again.
        $this->post($this->lessonUrl('/transcript/request'), ['language' => 'ar'])->assertSessionHas('status', 'transcript-requested');
        $this->inTenant($this->a, fn () => $this->assertSame(1, AiRequest::query()->count()));

        $body = (string) json_encode(['VideoGuid' => 'guid-a', 'Status' => 9]);
        $this->call('POST', $this->central('/webhooks/video'), [], [], [], [
            'HTTP_X_BUNNYSTREAM_SIGNATURE' => hash_hmac('sha256', $body, 'fake-webhook-key'),
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertNoContent();

        $this->inTenant($this->a, function () {
            $lesson = $this->lesson->fresh();
            $this->assertSame('ready', $lesson->transcript_status);
            $this->assertSame('Fake transcript line one. Fake transcript line two.', $lesson->transcript);
            // The captions event does not touch the video's own status.
            $this->assertSame('ready', $this->asset->fresh()->status);
        });
    }

    public function test_bunny_is_asked_to_transcribe_and_captions_are_read_from_the_pull_zone(): void
    {
        config([
            'm3een.video.provider' => 'bunny',
            'm3een.video.bunny.library_id' => '12345',
            'm3een.video.bunny.api_key' => 'api-key',
            'm3een.video.bunny.cdn_host' => 'vz-test.b-cdn.net',
        ]);
        $this->app->forgetInstance(VideoProvider::class);
        Http::fake([
            'video.bunnycdn.com/*' => Http::response(['success' => true]),
            'vz-test.b-cdn.net/*' => Http::response("WEBVTT\n\n1\n00:00:00.000 --> 00:00:03.000\nالخلية هي وحدة البناء.\n\n2\n00:00:03.000 --> 00:00:06.000\nالخلية هي وحدة البناء.\n"),
        ]);
        $provider = app(VideoProvider::class);
        $asset = $this->inTenant($this->a, fn () => $this->asset->forceFill(['provider' => 'bunny', 'provider_library_id' => '12345'])->fresh());

        $provider->requestTranscript($asset, 'ar');
        $vtt = $provider->fetchCaptions($asset, 'ar');

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://video.bunnycdn.com/library/12345/videos/guid-a/transcribe'
            && $r->method() === 'POST' && $r['sourceLanguage'] === 'ar' && $r['targetLanguages'] === ['ar'] && $r->hasHeader('AccessKey', 'api-key'));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://vz-test.b-cdn.net/guid-a/captions/ar.vtt');
        $this->assertSame('الخلية هي وحدة البناء.', LessonTranscripts::vttToText((string) $vtt));
    }

    public function test_staff_can_type_a_transcript_and_publish_an_edited_ai_summary(): void
    {
        $this->turnOn();
        $this->actingAs($this->owner)->post($this->lessonUrl('/summary'))->assertSessionHasErrors('summary');

        $this->put($this->lessonUrl('/transcript'), ['transcript' => str_repeat('الخلية هي وحدة بناء الكائن الحي. ', 10).' اتصل على 01001234567'])
            ->assertSessionHas('status', 'transcript-saved');

        $this->fake()->queue(new AiReply("الدرس عن الخلية.\n- الخلية وحدة البناء.\nتذكّر: الخلية أساس الحياة.", 'claude-sonnet-5-5', 800, 200));
        $this->post($this->lessonUrl('/summary'))->assertSessionHas('status', 'summary-drafted');

        $prompt = $this->fake()->prompts[0];
        $this->assertStringContainsString('الخلية هي وحدة بناء', $prompt->messages[0]['content']);
        $this->assertStringNotContainsString('01001234567', $prompt->messages[0]['content']);

        // A draft: students do not see it yet.
        $this->inTenant($this->a, fn () => $this->assertFalse($this->lesson->fresh()->summary_published));
        $student = $this->enrolledStudent();
        $this->actingAs($student)->get($this->learnUrl())->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.summary', null));
        $this->post($this->lessonUrl('/summary'))->assertForbidden();
        $this->put($this->lessonUrl('/summary'), ['summary' => 'x', 'published' => true])->assertForbidden();

        $this->actingAs($this->owner)->put($this->lessonUrl('/summary'), ['summary' => 'ملخص معدّل.', 'published' => true])
            ->assertSessionHas('status', 'summary-saved');
        $this->actingAs($student)->get($this->learnUrl())
            ->assertInertia(fn (AssertableInertia $p) => $p->where('lesson.summary', 'ملخص معدّل.'));
    }

    public function test_the_question_generator_offers_lessons_that_only_have_a_transcript(): void
    {
        $this->turnOn();
        $bank = $this->inTenant($this->a, function () {
            $this->lesson->forceFill(['transcript' => str_repeat('الخلية هي وحدة بناء الكائن الحي. ', 10), 'transcript_status' => 'ready'])->save();

            return QuestionBank::query()->create(['course_id' => $this->course->id, 'title' => 'Cells']);
        });

        $this->actingAs($this->owner)->get($this->host($this->a, "/manage/courses/{$this->course->id}/banks/{$bank->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('ai.lessons', 1));
    }

    private function lessonUrl(string $suffix): string
    {
        return $this->host($this->a, "/manage/courses/{$this->course->id}/lessons/{$this->lesson->id}{$suffix}");
    }

    private function learnUrl(): string
    {
        return $this->host($this->a, "/learn/{$this->course->slug}/lessons/{$this->lesson->id}");
    }

    private function enrolledStudent(): User
    {
        $student = $this->member($this->a, 'student');
        $this->enroll($this->a, $this->course, $student);

        return $student;
    }

    private function turnOn(): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['ai_enabled' => true])->save());
    }

    private function fake(): FakeAiProvider
    {
        $provider = app(AiProvider::class);
        $this->assertInstanceOf(FakeAiProvider::class, $provider);

        return $provider;
    }
}
