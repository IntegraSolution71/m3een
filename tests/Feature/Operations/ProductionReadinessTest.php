<?php

namespace Tests\Feature\Operations;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 9: what the production setup in docs/deployment.md relies on.
 */
class ProductionReadinessTest extends TestCase
{
    /** Academy files live on S3-compatible storage in production (DEP-01). */
    public function test_the_s3_files_disk_can_be_built(): void
    {
        config(['filesystems.disks.s3' => [
            'driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'auto', 'bucket' => 'm3een-files',
            'endpoint' => 'https://example-account.r2.cloudflarestorage.com', 'use_path_style_endpoint' => true,
        ]]);

        $this->assertInstanceOf(AwsS3V3Adapter::class, Storage::disk('s3'));
    }

    /** The scheduler container runs every job the phases depend on. */
    public function test_the_schedule_holds_every_m3een_job(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn (Event $e) => (string) $e->command)->implode("\n");

        foreach (['m3een:domains-check', 'm3een:live-reminders', 'm3een:payments-reconcile', 'm3een:payments-reconcile --verify-paid', 'm3een:billing-run', 'm3een:messages-release', 'm3een:webhooks-retry', 'auth:clear-resets', 'queue:prune-failed'] as $command) {
            $this->assertStringContainsString($command, $commands, "{$command} is not scheduled.");
        }
    }

    public function test_the_heartbeat_is_scheduled_only_when_configured(): void
    {
        $this->assertFalse(collect(app(Schedule::class)->events())->contains(fn (Event $e) => $e->description === 'heartbeat'));

        config(['monitoring.heartbeat_url' => 'https://hc.example.com/ping/abc']);
        $this->app->forgetInstance(Schedule::class);
        $this->app->singleton(Schedule::class, fn () => new Schedule);
        Facade::clearResolvedInstances();
        require base_path('routes/console.php');

        $this->assertTrue(collect(app(Schedule::class)->events())->contains(fn (Event $e) => $e->description === 'heartbeat'));
    }
}
