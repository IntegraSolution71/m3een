<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The academy's library and blog (Phase 2).
 *
 * - library_posts: an article (blog) or a resource (downloads with a short
 *   description), written as plain paragraphs; no HTML is stored or shown.
 *   files_for: who may download the attachments (everyone, or signed-in
 *   members of the academy).
 * - library_files: the post's downloads, in order, with a download count.
 */
return new class extends Migration
{
    private const string PURPOSES = "'logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource', 'teacher_photo', 'answer_file', 'payment_receipt'";

    public function up(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement('ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('.self::PURPOSES.", 'library_cover', 'library_file'))");

        Schema::create('library_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('kind', 10)->default('article');
            $table->string('slug', 120);
            $table->string('title', 200);
            $table->string('excerpt', 400)->nullable();
            $table->text('body')->nullable();
            $table->string('category', 60)->nullable();
            $table->uuid('cover_file_id')->nullable();
            $table->string('files_for', 10)->default('everyone');
            $table->string('status', 10)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->uuid('author_membership_id')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'status', 'published_at']);
        });
        DB::statement("ALTER TABLE library_posts ADD CONSTRAINT library_posts_kind_check CHECK (kind IN ('article', 'resource'))");
        DB::statement("ALTER TABLE library_posts ADD CONSTRAINT library_posts_status_check CHECK (status IN ('draft', 'published'))");
        DB::statement("ALTER TABLE library_posts ADD CONSTRAINT library_posts_files_for_check CHECK (files_for IN ('everyone', 'members'))");
        Rls::tenantForeignKey('library_posts', 'cover_file_id', 'files', 'SET NULL (cover_file_id)');
        Rls::tenantForeignKey('library_posts', 'author_membership_id', 'memberships', 'SET NULL (author_membership_id)');
        Rls::protectTenantTable('library_posts');

        Schema::create('library_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('post_id');
            $table->uuid('file_id');
            $table->string('title', 200);
            $table->integer('position')->default(0);
            $table->integer('downloads')->default(0);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'file_id']);
            $table->index(['tenant_id', 'post_id', 'position']);
        });
        Rls::tenantForeignKey('library_files', 'post_id', 'library_posts', 'CASCADE');
        Rls::tenantForeignKey('library_files', 'file_id', 'files', 'CASCADE');
        Rls::protectTenantTable('library_files');
    }

    public function down(): void
    {
        Schema::dropIfExists('library_files');
        Schema::dropIfExists('library_posts');
        DB::statement("DELETE FROM files WHERE purpose IN ('library_cover', 'library_file')");
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement('ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('.self::PURPOSES.'))');
    }
};
