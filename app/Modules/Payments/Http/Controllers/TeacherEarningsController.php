<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Payments\Services\TeacherEarnings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Teacher earnings: the share of course sales each teacher earns, set per
 * course and teacher, and the report built from paid orders. Finance staff
 * see and set everyone's; a teacher sees their own under /my-earnings.
 */
class TeacherEarningsController extends Controller
{
    public function __construct(
        private readonly OrderAccess $access,
        private readonly TeacherEarnings $earnings,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canSeeReports($me), 403);
        [$from, $to] = $this->period($request);
        $lines = $this->earnings->lines($from, $to);
        $names = $this->names(array_column($lines, 'membership_id'));

        $teachers = collect($lines)->groupBy('membership_id')->map(fn ($rows, $id) => [
            'membership_id' => $id,
            'name' => $names[$id] ?? '—',
            'totals' => $rows->groupBy('currency')->map(fn ($c, $currency) => [
                'currency' => $currency,
                'basis' => $c->sum('basis'),
                'earned' => $c->sum('earned'),
            ])->values(),
            'courses' => $rows->values(),
        ])->sortBy('name')->values();

        $shares = CourseInstructor::query()
            ->with(['course:id,title', 'membership.user:id,name'])
            ->get()
            ->sortBy(fn (CourseInstructor $i) => $i->course->title.' '.$i->membership->user->name)
            ->map(fn (CourseInstructor $i) => [
                'id' => $i->id,
                'course' => $i->course->title,
                'teacher' => $i->membership->user->name,
                'role' => $i->role,
                'percent' => $i->revenue_share_percent === null ? null : (float) $i->revenue_share_percent,
            ])->values();

        return Inertia::render('manage/teacher-earnings', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'teachers' => $teachers,
            'shares' => $shares,
            'canExport' => $this->access->canExport($me),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canSeeReports($me) && $this->access->canExport($me), 403);
        [$from, $to] = $this->period($request);
        $lines = $this->earnings->lines($from, $to);
        $names = $this->names(array_column($lines, 'membership_id'));

        return response()->streamDownload(function () use ($lines, $names) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['teacher', 'course', 'currency', 'share_percent', 'courses_sold', 'basis', 'earned'], escape: '');
            foreach ($lines as $l) {
                fputcsv($out, [
                    self::safe($names[$l['membership_id']] ?? ''), self::safe($l['course']), $l['currency'], number_format($l['percent'], 2, '.', ''),
                    $l['sold'], number_format($l['basis'] / 100, 2, '.', ''), number_format($l['earned'] / 100, 2, '.', ''),
                ], escape: '');
            }
            fclose($out);
        }, 'teacher-earnings-'.$from->toDateString().'-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function updateShare(Request $request, CourseInstructor $instructor): RedirectResponse
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canSeeReports($me), 403);
        $percent = $request->validate(['percent' => ['nullable', 'numeric', 'min:0.01', 'max:100', 'decimal:0,2']])['percent'] ?? null;

        $others = (float) CourseInstructor::query()
            ->where('course_id', $instructor->course_id)
            ->whereKeyNot($instructor->id)
            ->sum('revenue_share_percent');
        if ($percent !== null && $others + (float) $percent > 100) {
            throw ValidationException::withMessages(['percent' => __('The teachers of one course cannot share more than 100%.')]);
        }

        $instructor->update(['revenue_share_percent' => $percent]);

        return back()->with('status', 'share-saved');
    }

    /** A teacher's own earnings. */
    public function mine(Request $request): Response
    {
        $me = $this->access->me($request->user()->id) ?? abort(403);
        abort_unless(CourseInstructor::query()->where('membership_id', $me->id)->whereNotNull('revenue_share_percent')->exists(), 404);
        [$from, $to] = $this->period($request);
        $lines = $this->earnings->lines($from, $to, $me->id);

        return Inertia::render('my-earnings', [
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'lines' => $lines,
            'totals' => collect($lines)->groupBy('currency')->map(fn ($c, $currency) => [
                'currency' => $currency,
                'basis' => $c->sum('basis'),
                'earned' => $c->sum('earned'),
            ])->values(),
            'shares' => CourseInstructor::query()->where('membership_id', $me->id)->whereNotNull('revenue_share_percent')
                ->with('course:id,title')->get()
                ->map(fn (CourseInstructor $i) => ['course' => $i->course->title, 'percent' => (float) $i->revenue_share_percent]),
        ]);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function names(array $ids): array
    {
        return Membership::query()->whereIn('id', array_unique($ids))->with('user:id,name')->get()
            ->mapWithKeys(fn (Membership $m) => [$m->id => $m->user->name])->all();
    }

    /** Text that a spreadsheet would read as a formula is kept as text. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : CarbonImmutable::now()->startOfMonth();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();

        return [$from, $to->min($from->addYears(2)->endOfDay())];
    }
}
