<?php

namespace Tests\Feature\Isolation;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Mail\InvitationMail;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Models\Invitation;
use App\Modules\Organization\Services\Invitations;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Models\SupportTicketMessage;
use App\Modules\Support\Services\SupportTickets;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for phase 7: support tickets, their messages, support
 * access grants and staff invitations are tenant tables under row-level
 * security; another academy's ids answer 404 on every new address, on
 * the academy host and on admin.m3een.io; and the platform-wide reading
 * functions return metadata only.
 */
class PlatformAdminIsolationTest extends TestCase
{
    use CreatesBilling, CreatesTenants, RefreshDatabase;

    private const array TABLES = ['support_tickets', 'support_ticket_messages', 'support_access_grants', 'academy_invitations'];

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, string> */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->onPlan($this->academy('alpha'), 'business');
        $this->b = $this->onPlan($this->academy('bravo'), 'business');
        $this->bIds = $this->seedB();
    }

    public function test_the_new_tables_are_tenant_tables_with_forced_row_level_security(): void
    {
        foreach (self::TABLES as $table) {
            $row = DB::selectOne(<<<'SQL'
                SELECT c.relrowsecurity AS rls, c.relforcerowsecurity AS forced,
                       EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant_isolation') AS policy
                FROM pg_class c WHERE c.relname = ?
            SQL, [$table]);

            $this->assertNotNull($row, "{$table} is missing.");
            $this->assertTrue($row->rls && $row->forced && $row->policy, "{$table} is not protected by row-level security.");
        }
    }

    public function test_academy_a_sees_none_of_academy_b_rows(): void
    {
        $this->inTenant($this->a, function () {
            foreach (self::TABLES as $table) {
                $this->assertSame(0, DB::table($table)->count(), "{$table} leaks rows from another academy.");
            }
            $this->assertNull(SupportTicket::query()->find($this->bIds['ticket']));
        });
        $this->inTenant($this->b, fn () => $this->assertSame(1, SupportTicket::query()->count()));
    }

    public function test_rows_cannot_point_at_another_academy(): void
    {
        $this->expectException(QueryException::class);
        $this->inTenant($this->a, fn () => DB::table('support_ticket_messages')->insert([
            'id' => fake()->uuid(), 'tenant_id' => $this->a->id, 'ticket_id' => $this->bIds['ticket'],
            'side' => 'academy', 'body' => 'x', 'internal' => false, 'created_at' => now(),
        ]));
    }

    public function test_academy_addresses_answer_404_for_another_academys_ids(): void
    {
        $owner = $this->ownerOf($this->a);
        $confirmed = ['auth.password_confirmed_at' => time()];
        $b = $this->bIds;

        $this->actingAs($owner)->get($this->host($this->a, '/manage/support/'.$b['ticket']))->assertNotFound();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support/'.$b['ticket'].'/messages'), ['body' => 'x'])->assertNotFound();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support/'.$b['ticket'].'/close'))->assertNotFound();
        $this->actingAs($owner)->withSession($confirmed)->post($this->host($this->a, '/manage/support-access/'.$b['grant'].'/approve'))->assertNotFound();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support-access/'.$b['grant'].'/decline'))->assertNotFound();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support-access/'.$b['grant'].'/revoke'))->assertNotFound();
        $this->actingAs($owner)->put($this->host($this->a, '/manage/organization/branches/'.$b['branch']), ['name' => ['en' => 'x']])->assertNotFound();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/organization/branches/'.$b['branch']))->assertNotFound();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/organization/branches/'.$b['branch'].'/departments'), ['name' => ['en' => 'x']])->assertNotFound();
        $this->actingAs($owner)->put($this->host($this->a, '/manage/organization/departments/'.$b['department']), ['name' => ['en' => 'x']])->assertNotFound();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/organization/departments/'.$b['department']))->assertNotFound();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/staff/invitations/'.$b['invitation']))->assertNotFound();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/staff/'.$b['membership'].'/roles'), ['role' => 'teacher'])->assertNotFound();
        $this->actingAs($owner)->put($this->host($this->a, '/manage/staff/'.$b['membership'].'/status'), ['suspended' => true])->assertNotFound();
        $this->actingAs($owner)->put($this->host($this->a, '/manage/roles/'.$b['role']), ['permissions' => []])->assertNotFound();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/roles/'.$b['role']))->assertNotFound();

        // A's own member given B's branch: the branch is not found.
        $mine = $this->membershipOf($this->a, $this->member($this->a, 'student'));
        $this->actingAs($owner)->post($this->host($this->a, '/manage/staff/'.$mine->id.'/roles'), ['role' => 'teacher', 'branch_id' => $b['branch']])->assertNotFound();

        // B's invitation link does not work on A's host.
        $this->actingAs(User::factory()->create(['email' => 'invitee@example.com']))
            ->get($this->host($this->a, '/invitations/'.$b['token']))->assertNotFound();

        // Nothing in B changed.
        $this->inTenant($this->b, function () use ($b) {
            $this->assertSame(SupportAccessGrant::REQUESTED, SupportAccessGrant::query()->find($b['grant'])->status);
            $this->assertNull(Invitation::query()->find($b['invitation'])->revoked_at);
            $this->assertNotNull(Department::query()->find($b['department']));
        });
    }

    public function test_admin_addresses_pair_the_academy_with_its_own_records(): void
    {
        $support = $this->staff('support');
        $b = $this->bIds;

        // B's ticket asked for under A is not found, in A's scope.
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->a->id.'/tickets/'.$b['ticket']))->assertNotFound();
        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/tickets/'.$b['ticket'].'/messages'), ['body' => 'x'])->assertNotFound();
        $this->actingAs($support)->put($this->admin('/tenants/'.$this->a->id.'/tickets/'.$b['ticket']), ['closed' => true])->assertNotFound();
        $this->actingAs($support)->post($this->admin('/tenants/'.$this->a->id.'/support-access/'.$b['grant'].'/withdraw'))->assertNotFound();
        $this->actingAs($support)->get($this->admin('/tenants/'.$b['ticket']))->assertNotFound();

        // Under its own academy it works.
        $this->actingAs($support)->get($this->admin('/tenants/'.$this->b->id.'/tickets/'.$b['ticket']))->assertOk();
    }

    public function test_platform_reading_functions_are_definer_functions_returning_metadata_only(): void
    {
        $functions = DB::select(<<<'SQL'
            SELECT p.proname, p.prosecdef, pg_get_userbyid(p.proowner) AS owner, p.proconfig
            FROM pg_proc p WHERE p.proname = ANY(?)
        SQL, ['{m3een_platform_tenant_directory,m3een_platform_domains,m3een_platform_payment_totals,m3een_platform_gateway_health,m3een_platform_ticket_queue,m3een_platform_support_grants,m3een_platform_audit_events,m3een_platform_auth_failures}']);
        $this->assertCount(8, $functions);
        foreach ($functions as $f) {
            $this->assertTrue($f->prosecdef, "{$f->proname} must be SECURITY DEFINER.");
            $this->assertSame('m3een_resolver', $f->owner);
            $this->assertStringContainsString('search_path', (string) $f->proconfig);
        }

        // No message bodies, credentials or personal data beyond the owner's contact.
        $queue = DB::select('SELECT * FROM m3een_platform_ticket_queue()');
        $this->assertCount(1, $queue);
        $this->assertObjectNotHasProperty('body', $queue[0]);
        $gateways = DB::select('SELECT * FROM m3een_platform_gateway_health()');
        foreach ($gateways as $g) {
            $this->assertObjectNotHasProperty('credentials', $g);
        }
        // Academy audit rows never come back from the platform log.
        $events = DB::select('SELECT * FROM m3een_platform_audit_events(now() - interval \'1 day\', now() + interval \'1 day\', NULL, 500)');
        foreach ($events as $e) {
            $this->assertObjectNotHasProperty('tenant_id', $e);
        }
        $this->assertSame(0, DB::selectOne('SELECT count(*) AS n FROM audit_logs WHERE tenant_id IS NULL')->n, 'The app role cannot read platform audit rows directly.');
    }

    public function test_the_app_role_cannot_delete_platform_settings(): void
    {
        $this->expectException(QueryException::class);
        DB::statement('DELETE FROM platform_settings');
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $owner = $this->ownerOf($this->b);
        $branch = $this->branch($this->b);
        $student = $this->member($this->b, 'student');
        $staff = $this->staff('support');

        return $this->inTenant($this->b, function () use ($owner, $branch, $student, $staff) {
            app(TenantContext::class)->set($this->b);
            $ownerMembership = $this->membershipOf($this->b, $owner);
            $ticket = app(SupportTickets::class)->open($owner, ['subject' => 'B secret', 'category' => 'other', 'priority' => 'normal', 'body' => 'B body']);
            $grant = SupportAccessGrant::query()->create(['requested_by' => $staff->id, 'reason' => 'B reason', 'hours' => 2, 'status' => SupportAccessGrant::REQUESTED]);
            $department = $branch->departments()->create(['name' => ['en' => 'B dept']]);
            app(Invitations::class)->invite($ownerMembership, 'invitee@example.com', 'teacher', $branch->id, null);
            $token = null;
            Mail::assertQueued(InvitationMail::class, function ($m) use (&$token) {
                $token = basename(parse_url($m->acceptUrl, PHP_URL_PATH));

                return true;
            });
            $role = Role::query()->create(['key' => 'b_custom', 'name' => ['en' => 'B custom'], 'is_system' => false]);

            return [
                'ticket' => $ticket->id,
                'message' => SupportTicketMessage::query()->where('ticket_id', $ticket->id)->value('id'),
                'grant' => $grant->id,
                'branch' => $branch->id,
                'department' => $department->id,
                'invitation' => Invitation::query()->sole()->id,
                'token' => $token,
                'membership' => $this->membershipOf($this->b, $student)->id,
                'role' => $role->id,
            ];
        });
    }
}
