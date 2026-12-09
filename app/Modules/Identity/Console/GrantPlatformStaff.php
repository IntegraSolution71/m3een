<?php

namespace App\Modules\Identity\Console;

use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Makes an existing M3een account a Bedaya staff member, or removes it.
 * Runs on the migrator connection: the running app cannot grant staff
 * roles to anyone, including itself.
 */
#[AsCommand(name: 'm3een:staff')]
class GrantPlatformStaff extends Command
{
    protected $signature = 'm3een:staff {email} {role? : super_admin, finance or support} {--revoke} {--database=migrator}';

    protected $description = 'Grant or revoke a Bedaya platform staff role';

    public function handle(): int
    {
        $db = DB::connection((string) $this->option('database'));
        $user = $db->table('users')->where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No M3een account with that e-mail. The person must sign up first.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $db->table('platform_staff')->where('user_id', $user->id)->delete();
            $this->audit($db, $user->id, 'platform_staff.revoked', null);
            $this->info('Staff role removed.');

            return self::SUCCESS;
        }

        $role = (string) $this->argument('role');
        if (! array_key_exists($role, config('m3een.roles.platform'))) {
            $this->error('Role must be one of: '.implode(', ', array_keys(config('m3een.roles.platform'))));

            return self::FAILURE;
        }

        $db->table('platform_staff')->updateOrInsert(
            ['user_id' => $user->id],
            ['role' => $role, 'mfa_enforced' => true, 'created_at' => now(), 'updated_at' => now()],
        );
        $this->audit($db, $user->id, 'platform_staff.granted', ['role' => $role]);
        $this->info("{$this->argument('email')} is now {$role}. Two-factor authentication will be required on the admin site.");

        return self::SUCCESS;
    }

    /** @param array<string, string>|null $after */
    private function audit(\Illuminate\Database\Connection $db, string $userId, string $action, ?array $after): void
    {
        $db->table('audit_logs')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid7(),
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $userId,
            'after' => $after === null ? null : json_encode($after),
            'created_at' => now(),
        ]);
    }
}
