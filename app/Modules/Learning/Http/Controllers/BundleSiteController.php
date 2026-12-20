<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Analytics\Services\PageViews;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\BundleEnrollment;
use App\Modules\Payments\Services\CheckoutService;
use App\Modules\People\Services\Guardians;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A bundle's page on the academy site, and self-enrollment in free ones.
 */
class BundleSiteController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function show(Request $request, string $slug): Response
    {
        $bundle = Bundle::query()->published()->where('slug', $slug)->firstOrFail();
        $me = $this->context->membershipFor($request->user()?->id);
        app(PageViews::class)->record($request, 'bundle', $bundle->id);
        $courses = $bundle->courses()->withCount(['lessons' => fn ($q) => $q->where('status', 'published')])->get();

        $paidUntil = $me !== null && $bundle->renews ? app(BundleEnrollment::class)->paidUntil($bundle, $me) : null;
        $enrolled = $me !== null && Enrollment::query()
            ->where('student_membership_id', $me->id)
            ->where('bundle_id', $bundle->id)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
            ->when($bundle->renews, fn ($q) => $q->where('expires_at', '>', now()))
            ->exists();

        $separate = $courses->sum('price_minor');

        return Inertia::render('site/bundle', [
            'bundle' => [
                ...$bundle->only(['id', 'slug', 'title', 'description', 'price_minor', 'currency', 'access_days', 'renews']),
                'is_free' => $bundle->isFree(),
                // What the courses cost separately, when they share the bundle's currency.
                'separate_minor' => $courses->every(fn (Course $c) => $c->currency === $bundle->currency) ? $separate : null,
            ],
            'courses' => $courses->map(fn (Course $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'title' => $c->title,
                'subtitle' => $c->subtitle,
                'level' => $c->level,
                'price_minor' => $c->price_minor,
                'currency' => $c->currency,
                'is_free' => $c->isFree(),
                'cover_url' => $c->coverUrl(),
                'lessons_count' => (int) $c->getAttribute('lessons_count'),
                'category' => null,
            ])->values(),
            'enrolled' => $enrolled,
            // Memberships: when the paid time ends, and whether the student may pay the next period now.
            'membership' => $bundle->renews ? [
                'paid_until' => $paidUntil?->toIso8601String(),
                'can_renew' => $me === null || app(BundleEnrollment::class)->canRenew($bundle, $me),
            ] : null,
            'paymentOptions' => $bundle->isFree() ? [] : app(CheckoutService::class)->accountsFor($bundle->currency)->pluck('provider')->values(),
            // A parent can buy for a linked child.
            'buyFor' => $bundle->isFree() ? [] : app(Guardians::class)->childrenForBuying($request->user()?->id),
        ]);
    }

    public function enroll(Request $request, string $slug, BundleEnrollment $bundles, MembershipService $memberships): RedirectResponse
    {
        $bundle = Bundle::query()->published()->where('slug', $slug)->firstOrFail();

        DB::transaction(function () use ($request, $bundle, $bundles, $memberships) {
            $me = $this->context->membershipFor($request->user()->id) ?? $memberships->joinAsStudent($request->user());
            abort_unless($me->isActive(), 403);
            $bundles->selfEnroll($bundle, $me);
        });

        return redirect()->route('learn.index')->with('status', 'enrolled');
    }
}
