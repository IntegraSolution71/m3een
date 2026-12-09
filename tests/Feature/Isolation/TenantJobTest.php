<?php

namespace Tests\Feature\Isolation;

use App\Modules\Organization\Models\Branch;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Jobs\TenantJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 8 (architecture doc): a job queued for A cannot read B's
 * data; a tenant job without a tenant id fails.
 */
class TenantJobTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CountBranchesJob::$seen = [];
    }

    public function test_a_job_runs_in_the_scope_of_the_academy_it_was_dispatched_from(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $this->branch($a);
        $this->branch($b);
        $this->branch($b);

        $this->inTenant($a, fn () => CountBranchesJob::dispatch());
        $this->inTenant($b, fn () => CountBranchesJob::dispatch());

        $this->assertSame([
            ['eloquent' => 1, 'raw_sql' => 1],
            ['eloquent' => 2, 'raw_sql' => 2],
        ], CountBranchesJob::$seen);
    }

    public function test_a_tenant_job_cannot_be_dispatched_without_an_academy(): void
    {
        $this->expectException(MissingTenantContext::class);

        CountBranchesJob::dispatch();
    }

    public function test_a_tenant_job_without_a_tenant_id_fails_when_it_runs(): void
    {
        $this->academy('alpha');
        $job = new CountBranchesJob(capture: false);

        $this->expectException(MissingTenantContext::class);

        dispatch_sync($job);
    }
}

class CountBranchesJob implements ShouldQueue
{
    use Dispatchable, Queueable, TenantJob;

    /** @var list<array{eloquent: int, raw_sql: int}> */
    public static array $seen = [];

    public function __construct(bool $capture = true)
    {
        if ($capture) {
            $this->captureTenant();
        }
    }

    public function handle(): void
    {
        self::$seen[] = [
            'eloquent' => Branch::query()->count(),
            // No tenant filter in this query: row-level security does it.
            'raw_sql' => DB::table('branches')->count(),
        ];
    }
}
