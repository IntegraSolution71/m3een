<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Models\Announcement;
use Illuminate\Support\Facades\DB;

/**
 * Who may announce to whom, and sending it.
 *
 * Academy-wide audiences (everyone, all students, all parents, all staff)
 * need announcements.manage everywhere. A course's or a class's students
 * need it on that course or class, so a teacher reaches their own.
 */
class AnnouncementService
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly Audience $audience,
        private readonly Notifier $notifier,
    ) {}

    public function canSendTo(?Membership $me, string $audience, ?Course $course = null, ?ClassGroup $class = null): bool
    {
        if ($me === null) {
            return false;
        }

        return match ($audience) {
            'course' => $course !== null && $this->authorizer->allows($me, 'announcements.manage', $course->scopeFor($me->id)),
            'class' => $class !== null && $this->authorizer->allows($me, 'announcements.manage', $class->scopeFor()),
            default => in_array($audience, Announcement::ACADEMY_AUDIENCES, true) && $this->authorizer->allowsEverywhere($me, 'announcements.manage'),
        };
    }

    /** @return list<string> */
    public function recipients(Announcement $announcement): array
    {
        $ids = match ($announcement->audience) {
            'academy' => $this->audience->withRoles(null),
            'students' => $this->audience->withRoles(['student']),
            'parents' => $this->audience->withRoles(['parent']),
            'staff' => $this->audience->withRoles(null, ['student', 'parent']),
            'course' => $this->withParents($this->audience->courseStudents((string) $announcement->course_id), $announcement->include_parents),
            'class' => $this->withParents($this->audience->classStudents((string) $announcement->class_group_id), $announcement->include_parents),
            default => [],
        };

        return array_values(array_diff($ids, [$announcement->author_membership_id]));
    }

    public function publish(Announcement $announcement): Announcement
    {
        return DB::transaction(function () use ($announcement) {
            $recipients = $this->recipients($announcement);
            $announcement->forceFill(['recipients_count' => count($recipients), 'published_at' => now()])->save();

            $this->notifier->send($recipients, 'announcement', [
                'title' => $announcement->title,
                'announcement' => $announcement->id,
            ], '/announcements/'.$announcement->id, $announcement->send_email, $announcement->send_messages);

            return $announcement;
        });
    }

    /**
     * @param  list<string>  $students
     * @return list<string>
     */
    private function withParents(array $students, bool $include): array
    {
        return $include ? array_values(array_unique([...$students, ...$this->audience->parentsOf($students)])) : $students;
    }
}
