<?php

namespace Tests\Feature\Audit;

use App\Modules\Audit\AuditLogger;
use App\Modules\Audit\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use LogicException;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_creating_an_academy_is_recorded_in_that_academys_log(): void
    {
        $a = $this->academy('alpha');

        $actions = $this->inTenant($a, fn () => AuditLog::query()->pluck('action')->all());

        $this->assertContains('tenants.created', $actions);
        $this->assertContains('memberships.created', $actions);
        $this->assertContains('membership_roles.created', $actions);
    }

    public function test_signing_in_on_an_academy_is_recorded_for_that_academy_only(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $user = $this->member($a, 'student');

        $this->post($this->host($a, '/login'), ['email' => $user->email, 'password' => 'password']);
        $this->post($this->host($a, '/logout'));
        $this->post($this->host($a, '/login'), ['email' => $user->email, 'password' => 'wrong']);

        $aEntries = $this->inTenant($a, fn () => AuditLog::query()->where('action', 'like', 'auth.%')->pluck('action')->all());
        $bEntries = $this->inTenant($b, fn () => AuditLog::query()->where('action', 'like', 'auth.%')->count());

        $this->assertEqualsCanonicalizing(['auth.login', 'auth.logout', 'auth.failed'], $aEntries);
        $this->assertSame(0, $bEntries);
    }

    public function test_secrets_are_never_written_to_the_log(): void
    {
        $a = $this->academy('alpha');
        $user = $this->member($a, 'student');

        $this->inTenant($a, fn () => $user->forceFill(['password' => 'new-secret-password', 'name' => 'Renamed'])->save());

        $entry = $this->inTenant($a, fn () => AuditLog::query()->where('action', 'users.updated')->latest('created_at')->firstOrFail());

        $this->assertSame('Renamed', $entry->after['name']);
        $this->assertArrayNotHasKey('password', $entry->after);
        $this->assertStringNotContainsString('new-secret-password', json_encode($entry->getAttributes()));
    }

    public function test_entries_cannot_be_changed_or_deleted(): void
    {
        $a = $this->academy('alpha');
        $entry = $this->inTenant($a, fn () => AuditLog::query()->firstOrFail());

        // Through the model.
        try {
            $this->inTenant($a, fn () => $entry->delete());
            $this->fail('An audit entry was deleted.');
        } catch (LogicException) {
        }

        // Through SQL as the application role: no UPDATE or DELETE right.
        foreach (["UPDATE audit_logs SET action = 'x'", 'DELETE FROM audit_logs'] as $sql) {
            try {
                $this->inTenant($a, fn () => DB::statement($sql));
                $this->fail("{$sql} was allowed.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('permission denied', $e->getMessage());
            }
        }

        // Even the schema owner is stopped: triggers refuse UPDATE, DELETE
        // and TRUNCATE for every role.
        $triggers = DB::select(<<<'SQL'
            SELECT tgname FROM pg_trigger
            WHERE tgrelid = 'audit_logs'::regclass AND NOT tgisinternal AND tgenabled = 'O'
            ORDER BY tgname
        SQL);
        $this->assertSame(['audit_logs_no_truncate', 'audit_logs_no_update'], array_column($triggers, 'tgname'));
    }

    public function test_an_academy_cannot_read_platform_events_or_other_academies_entries(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        app(AuditLogger::class)->record('platform.MARKER');
        $this->inTenant($b, fn () => app(AuditLogger::class)->record('bravo.MARKER'));

        $visible = $this->inTenant($a, fn () => AuditLog::query()->pluck('action')->all());

        $this->assertNotContains('platform.MARKER', $visible);
        $this->assertNotContains('bravo.MARKER', $visible);
        $this->assertSame(0, DB::table('audit_logs')->count(), 'Rows visible with no tenant in scope.');
    }

    public function test_an_academy_cannot_write_an_entry_for_another_academy_or_the_platform(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        foreach ([$b->id, null] as $target) {
            try {
                $this->inTenant($a, fn () => AuditLog::query()->create(['tenant_id' => $target, 'action' => 'forged']));
                $this->fail('A forged audit entry was accepted.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('row-level security', $e->getMessage());
            }
        }
    }

    public function test_the_owner_sees_the_audit_page_and_a_student_does_not(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $this->inTenant($b, fn () => app(AuditLogger::class)->record('bravo.MARKER'));
        $student = $this->member($a, 'student');

        // A new academy writes over 100 entries (roles, permissions, pages) in
        // one transaction, so look at its own creation through the filter.
        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/audit-log?action=tenants'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('audit-log/index')
                ->where('entries.data', fn ($rows) => collect($rows)->pluck('action')->contains('tenants.created')));

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/audit-log?action=bravo'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('entries.data', []));

        $this->actingAs($student)->get($this->host($a, '/audit-log'))->assertForbidden();
    }
}
