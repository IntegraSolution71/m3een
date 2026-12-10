<?php

namespace App\Modules\Certificates\Services;

use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateTemplate;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues, revokes and renders certificates.
 *
 * A certificate is issued automatically when an enrollment completes in a
 * course that has certificates turned on; staff with students.manage may
 * also issue one by hand (for work done outside the platform). One
 * certificate per enrollment: issuing again returns the same one, and a
 * revoked certificate is only restored by staff.
 */
class CertificateService
{
    /** Serial alphabet without look-alike characters (0/O, 1/I/L). */
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function issueOnCompletion(Enrollment $enrollment): ?Certificate
    {
        $course = $enrollment->course;

        if (! $course->certificate_enabled || $enrollment->completed_at === null) {
            return null;
        }

        return $this->find($enrollment) ?? $this->create($enrollment, $course, null);
    }

    public function issueManually(Enrollment $enrollment, Membership $by): Certificate
    {
        if ($enrollment->status === Enrollment::STATUS_REVOKED) {
            throw ValidationException::withMessages(['certificate' => __('This student no longer has access to the course.')]);
        }

        $existing = $this->find($enrollment);

        if ($existing !== null) {
            if ($existing->revoked_at !== null) {
                $existing->update(['revoked_at' => null, 'revoked_reason' => null, 'issued_by' => $by->id]);
            }

            return $existing;
        }

        return $this->create($enrollment, $enrollment->course, $by);
    }

    public function revoke(Certificate $certificate, ?string $reason): Certificate
    {
        $certificate->update(['revoked_at' => now(), 'revoked_reason' => $reason]);

        return $certificate;
    }

    /**
     * What the certificate page shows. The template is the course's,
     * else the academy's default, else M3een's built-in wording.
     *
     * @return array<string, mixed>
     */
    public function render(Certificate $certificate, string $academyName): array
    {
        $template = $certificate->template ?? CertificateTemplate::query()->where('is_default', true)->first();
        $locale = $template->locale ?? ($certificate->course->language ?? 'ar');
        $defaults = self::builtIn($locale);
        $date = $certificate->issued_at->settings(['locale' => $locale])->translatedFormat('j F Y');

        $fill = fn (string $text) => strtr($text, [
            ':student' => $certificate->student_name,
            ':course' => $certificate->course_title,
            ':academy' => $academyName,
            ':date' => $date,
        ]);

        return [
            'serial' => $certificate->serial,
            'valid' => $certificate->isValid(),
            'revoked_at' => $certificate->revoked_at?->toIso8601String(),
            'student_name' => $certificate->student_name,
            'course_title' => $certificate->course_title,
            'issued_at' => $certificate->issued_at->toIso8601String(),
            'issued_on' => $date,
            'heading' => $fill($template->heading ?? $defaults['heading']),
            'body' => $fill($template->body ?? $defaults['body']),
            'signature_name' => $template?->signature_name,
            'signature_title' => $template?->signature_title,
            'accent_color' => $template?->accent_color,
            'locale' => $locale,
            'dir' => in_array($locale, (array) config('m3een.rtl_locales'), true) ? 'rtl' : 'ltr',
        ];
    }

    /** @return array{heading: string, body: string} */
    public static function builtIn(string $locale): array
    {
        return $locale === 'ar'
            ? ['heading' => 'شهادة إتمام', 'body' => 'تشهد :academy بأن :student قد أتم بنجاح دورة «:course» بتاريخ :date.']
            : ['heading' => 'Certificate of completion', 'body' => ':academy certifies that :student has successfully completed the course ":course" on :date.'];
    }

    private function find(Enrollment $enrollment): ?Certificate
    {
        return Certificate::query()->where('enrollment_id', $enrollment->id)->first();
    }

    private function create(Enrollment $enrollment, Course $course, ?Membership $by): Certificate
    {
        return DB::transaction(function () use ($enrollment, $course, $by) {
            $templateId = $course->certificate_template_id
                ?? CertificateTemplate::query()->where('is_default', true)->value('id');

            return Certificate::query()->create([
                'enrollment_id' => $enrollment->id,
                'student_membership_id' => $enrollment->student_membership_id,
                'course_id' => $course->id,
                'template_id' => $templateId,
                'serial' => $this->newSerial(),
                'student_name' => $enrollment->student->user->name,
                'course_title' => $course->title,
                'issued_at' => now(),
                'issued_by' => $by?->id,
            ]);
        });
    }

    /** Twelve random characters in three groups, e.g. "K7QM-4XT9-PB2W". */
    private function newSerial(): string
    {
        do {
            $chars = '';
            for ($i = 0; $i < 12; $i++) {
                $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $serial = implode('-', str_split($chars, 4));
        } while (Certificate::query()->where('serial', $serial)->exists());

        return $serial;
    }
}
