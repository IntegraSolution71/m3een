<?php

namespace App\Modules\People\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\GuardianInvite;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Parents linking themselves. The student makes a code (valid for a few
 * days, one use) and gives it to the parent; the parent enters it. The
 * student can remove a parent at any time.
 */
class ParentLinks
{
    /** No 0/O, 1/I/L: easy to read out over the phone. */
    private const string ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const int CODE_LENGTH = 8;

    public const int VALID_DAYS = 7;

    public function __construct(
        private readonly MembershipService $memberships,
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
    ) {}

    /** A new code for the student; earlier unused codes stop working. */
    public function newCode(Membership $student): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        DB::transaction(function () use ($student, $code) {
            GuardianInvite::query()
                ->where('student_membership_id', $student->id)
                ->whereNull('used_at')
                ->update(['expires_at' => now()]);

            $invite = GuardianInvite::query()->create([
                'student_membership_id' => $student->id,
                'code_hash' => self::hash($code),
                'expires_at' => now()->addDays(self::VALID_DAYS),
            ]);
            $this->audit->record('people.parent_code_created', $invite);
        });

        return $code;
    }

    /** The student's code that still works, if any (without the code itself). */
    public function openInvite(Membership $student): ?GuardianInvite
    {
        return GuardianInvite::query()
            ->where('student_membership_id', $student->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest()
            ->first();
    }

    /**
     * Links the member who typed the code as a parent of the student who
     * made it. The member gains the parent role in this academy.
     */
    public function redeem(Membership $parent, string $code, ?string $relationship): Membership
    {
        $normalized = strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');

        $student = DB::transaction(function () use ($parent, $normalized, $relationship) {
            $invite = GuardianInvite::query()
                ->where('code_hash', self::hash($normalized))
                ->lockForUpdate()
                ->first();

            if ($invite === null || ! $invite->isOpen()) {
                throw ValidationException::withMessages(['code' => __('This code is not valid or has expired. Ask your child to make a new one.')]);
            }
            if ($invite->student_membership_id === $parent->id) {
                throw ValidationException::withMessages(['code' => __('You cannot link yourself as your own parent.')]);
            }

            $student = Membership::query()->with('user:id,name')->findOrFail($invite->student_membership_id);
            $this->memberships->assign($parent, 'parent');

            $link = GuardianLink::query()->updateOrCreate(
                ['parent_membership_id' => $parent->id, 'student_membership_id' => $student->id],
                ['relationship' => $relationship, 'verified_at' => now()],
            );
            $invite->forceFill(['used_at' => now(), 'used_by' => $parent->id])->save();
            $this->audit->record('people.parent_linked_by_code', $link, after: ['student' => $student->id, 'parent' => $parent->id]);

            return $student;
        });
        $this->context->forgetMembership();

        // The student hears about every new parent: a code that leaked is noticed.
        $parent->loadMissing('user:id,name');
        $this->notifier->send([$student->id], 'parent_linked', ['name' => $parent->user->name], '/family');

        return $student;
    }

    /** The student removes a parent from their account. */
    public function unlink(Membership $student, GuardianLink $link): void
    {
        abort_unless($link->student_membership_id === $student->id, 404);

        $link->delete();
        $this->audit->record('people.parent_unlinked_by_student', $link, before: ['parent' => $link->parent_membership_id]);
    }

    private static function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
