<?php

namespace Tests\Feature\Library;

use App\Modules\Files\Models\StoredFile;
use App\Modules\Library\Models\LibraryFile;
use App\Modules\Library\Models\LibraryPost;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The academy's library: editors write articles and resources with a
 * cover and downloads; visitors see published posts only; members-only
 * files need a member; other people and academies cannot edit.
 */
class LibraryTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('m3een.files_disk'));
    }

    public function test_an_editor_writes_publishes_and_visitors_read_and_download(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->post($this->host($a, '/manage/library'), ['title' => 'Exam Tips 2026', 'kind' => 'article'])
            ->assertSessionHasNoErrors();
        $post = $this->inTenant($a, fn () => LibraryPost::query()->sole());
        $this->assertSame('exam-tips-2026', $post->slug);
        $this->assertSame('draft', $post->status);

        // A draft is not on the site.
        $this->get($this->host($a, '/library/exam-tips-2026'))->assertNotFound();

        $this->put($this->host($a, "/manage/library/{$post->id}"), [
            'kind' => 'resource', 'title' => 'Exam tips', 'slug' => 'exam-tips', 'excerpt' => 'Short tips.',
            'body' => "First paragraph.\n\nSecond paragraph.", 'category' => 'Guides', 'files_for' => 'everyone', 'status' => 'published',
        ])->assertSessionHasNoErrors();
        $this->post($this->host($a, "/manage/library/{$post->id}/files"), ['file' => UploadedFile::fake()->create('tips.pdf', 20, 'application/pdf')])
            ->assertSessionHasNoErrors();
        $this->post($this->host($a, "/manage/library/{$post->id}/cover"), ['file' => UploadedFile::fake()->image('cover.png', 800, 450)])
            ->assertSessionHasNoErrors();

        $file = $this->inTenant($a, fn () => LibraryFile::query()->sole());
        $this->assertSame('tips.pdf', $file->title);
        $this->assertNotNull($this->inTenant($a, fn () => $post->fresh()->published_at));

        auth()->logout();
        $this->get($this->host($a, '/library'))->assertOk()->assertInertia(fn ($p) => $p->component('site/library')
            ->has('posts.data', 1)->where('posts.data.0.files_count', 1)->where('categories', ['Guides']));
        $this->get($this->host($a, '/library?kind=article'))->assertInertia(fn ($p) => $p->has('posts.data', 0));
        $this->get($this->host($a, '/library?q=tips'))->assertInertia(fn ($p) => $p->has('posts.data', 1));
        $this->get($this->host($a, '/library/exam-tips'))->assertOk()->assertInertia(fn ($p) => $p->component('site/library-post')
            ->where('filesLocked', false)->where('files.0.url', '/library/files/'.$file->id));
        $this->get($this->host($a, '/'))->assertInertia(fn ($p) => $p->where('siteNav.library', true));

        $this->get($this->host($a, '/library/files/'.$file->id))->assertOk()->assertDownload('tips.pdf');
        $this->get($this->host($a, '/library/covers/'.$post->id))->assertOk();
        $this->assertSame(1, $this->inTenant($a, fn () => $file->fresh()->downloads));
    }

    public function test_members_only_files_need_a_member_of_the_academy(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->post($this->host($a, '/manage/library'), ['title' => 'Worksheets', 'kind' => 'resource']);
        $post = $this->inTenant($a, fn () => LibraryPost::query()->sole());
        $this->put($this->host($a, "/manage/library/{$post->id}"), [
            'kind' => 'resource', 'title' => 'Worksheets', 'slug' => 'worksheets', 'files_for' => 'members', 'status' => 'published',
        ])->assertSessionHasNoErrors();
        $this->post($this->host($a, "/manage/library/{$post->id}/files"), ['title' => 'Sheet 1', 'file' => UploadedFile::fake()->create('s1.pdf', 5, 'application/pdf')]);
        $file = $this->inTenant($a, fn () => LibraryFile::query()->sole());

        auth()->logout();
        $this->get($this->host($a, '/library/worksheets'))->assertInertia(fn ($p) => $p->where('filesLocked', true)->where('files.0.url', null));
        $this->get($this->host($a, '/library/files/'.$file->id))->assertForbidden();

        // Signed in elsewhere is not enough; a member of this academy is.
        $b = $this->academy('bravo');
        $this->actingAs($this->member($b, 'student'))->get($this->host($a, '/library/files/'.$file->id))->assertForbidden();
        $this->actingAs($this->member($a, 'student'))->get($this->host($a, '/library/files/'.$file->id))->assertOk();
    }

    public function test_only_editors_change_the_library_and_files_are_removed_with_posts(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->post($this->host($a, '/manage/library'), ['title' => 'News', 'kind' => 'article']);
        $post = $this->inTenant($a, fn () => LibraryPost::query()->sole());
        $this->post($this->host($a, "/manage/library/{$post->id}/files"), ['file' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]);
        $this->post($this->host($a, '/manage/library'), ['title' => 'News', 'kind' => 'article']);
        $this->assertSame(['news', 'news-2'], $this->inTenant($a, fn () => LibraryPost::query()->orderBy('slug')->pluck('slug')->all()));

        // Slugs are unique, and executable files are refused.
        $this->put($this->host($a, "/manage/library/{$post->id}"), ['kind' => 'article', 'title' => 'News', 'slug' => 'news-2', 'files_for' => 'everyone', 'status' => 'draft'])
            ->assertSessionHasErrors('slug');
        $this->post($this->host($a, "/manage/library/{$post->id}/files"), ['file' => UploadedFile::fake()->create('run.exe', 5, 'application/x-msdownload')])
            ->assertSessionHasErrors('file');

        $student = $this->member($a, 'student');
        $assistant = $this->member($a, 'teaching_assistant');
        foreach ([$student, $assistant] as $person) {
            $this->actingAs($person)->get($this->host($a, '/manage/library'))->assertForbidden();
            $this->put($this->host($a, "/manage/library/{$post->id}"), ['kind' => 'article', 'title' => 'Hacked', 'slug' => 'news', 'files_for' => 'everyone', 'status' => 'published'])->assertForbidden();
            $this->delete($this->host($a, "/manage/library/{$post->id}"))->assertForbidden();
        }

        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->get($this->host($b, "/manage/library/{$post->id}"))->assertNotFound();

        $this->actingAs($owner)->delete($this->host($a, "/manage/library/{$post->id}"))->assertRedirect();
        $this->inTenant($a, function () {
            $this->assertSame(1, LibraryPost::query()->count());
            $this->assertSame(0, LibraryFile::query()->count());
            $this->assertSame(0, StoredFile::query()->where('purpose', 'library_file')->count());
        });
    }
}
