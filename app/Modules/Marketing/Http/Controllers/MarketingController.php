<?php

namespace App\Modules\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\MarketingLink;
use App\Modules\Marketing\Services\Coupons;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/marketing on an academy's host: coupons, tracking links and the
 * academy's own Google Analytics and Meta Pixel ids.
 *
 * Needs marketing.manage across the whole academy (a coupon or a pixel is
 * academy-wide). Creating and changing needs "marketing tools" on the
 * plan; pausing and removing always work, so nothing is stuck when the
 * plan changes.
 */
class MarketingController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
        private readonly Coupons $coupons,
    ) {}

    public function index(Request $request): Response
    {
        $this->marketer($request);
        $settings = AcademySettings::current();

        return Inertia::render('manage/marketing', [
            'enabled' => app(Entitlements::class)->allows('marketing_tools'),
            'coupons' => Coupon::query()->withCount('redemptions')->latest()->get()->map(fn (Coupon $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'description' => $c->description,
                'kind' => $c->kind,
                'value' => $c->value,
                'currency' => $c->currency,
                'applies_to' => $c->applies_to,
                'course_id' => $c->course_id,
                'bundle_id' => $c->bundle_id,
                'max_uses' => $c->max_uses,
                'uses' => $this->coupons->uses($c),
                'redeemed' => $c->redemptions_count,
                'starts_at' => $c->starts_at?->toIso8601String(),
                'ends_at' => $c->ends_at?->toIso8601String(),
                'is_active' => $c->is_active,
                'current' => $c->isCurrent(),
            ]),
            'links' => MarketingLink::query()->latest()->get()->map(fn (MarketingLink $l) => [
                'id' => $l->id,
                'slug' => $l->slug,
                'name' => $l->name,
                'target' => $l->target,
                'course_id' => $l->course_id,
                'bundle_id' => $l->bundle_id,
                'utm_source' => $l->utm_source,
                'utm_medium' => $l->utm_medium,
                'utm_campaign' => $l->utm_campaign,
                'clicks' => $l->clicks,
                'is_active' => $l->is_active,
                'url' => $this->context->require()->url('/go/'.$l->slug),
            ]),
            'courses' => Course::query()->orderBy('title')->get(['id', 'title', 'currency']),
            'bundles' => Bundle::query()->orderBy('title')->get(['id', 'title', 'currency']),
            'trackingIds' => [
                'ga_measurement_id' => $settings->ga_measurement_id,
                'meta_pixel_id' => $settings->meta_pixel_id,
            ],
            'announcement' => [
                'text' => $settings->announcement_text,
                'url' => $settings->announcement_url,
                'until' => $settings->announcement_until?->toIso8601String(),
            ],
        ]);
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        $me = $this->marketer($request);
        app(Entitlements::class)->ensureFeature('marketing_tools');

        $data = $this->couponData($request);
        if (Coupon::query()->where('code', $data['code'])->exists()) {
            throw ValidationException::withMessages(['code' => __('This code is already in use.')]);
        }

        Coupon::query()->create([...$data, 'created_by' => $me->id]);

        return back()->with('status', 'coupon-created');
    }

    public function updateCoupon(Request $request, string $coupon): RedirectResponse
    {
        $this->marketer($request);
        $model = Coupon::query()->findOrFail($coupon);

        app(Entitlements::class)->ensureFeature('marketing_tools');
        $data = $this->couponData($request);
        if (Coupon::query()->where('code', $data['code'])->whereKeyNot($model->id)->exists()) {
            throw ValidationException::withMessages(['code' => __('This code is already in use.')]);
        }
        // Used coupons keep their terms: what students paid stays explainable.
        if ($this->coupons->uses($model) > 0) {
            unset($data['code'], $data['kind'], $data['value'], $data['currency'], $data['applies_to'], $data['course_id'], $data['bundle_id']);
        }
        $model->update($data);

        return back()->with('status', 'coupon-updated');
    }

    /** Pausing or resuming: always allowed, whatever the plan. */
    public function couponActive(Request $request, string $coupon): RedirectResponse
    {
        $this->marketer($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        Coupon::query()->findOrFail($coupon)->update(['is_active' => $data['is_active']]);

        return back()->with('status', 'coupon-updated');
    }

    public function destroyCoupon(Request $request, string $coupon): RedirectResponse
    {
        $this->marketer($request);
        $model = Coupon::query()->findOrFail($coupon);

        // A coupon with history is paused instead: redemptions and orders
        // keep pointing at it.
        if ($model->redemptions()->exists() || Order::query()->where('coupon_id', $model->id)->exists()) {
            $model->update(['is_active' => false]);

            return back()->with('status', 'coupon-paused');
        }

        $model->delete();

        return back()->with('status', 'coupon-deleted');
    }

    public function storeLink(Request $request): RedirectResponse
    {
        $me = $this->marketer($request);
        app(Entitlements::class)->ensureFeature('marketing_tools');
        $data = $this->linkData($request);

        if (MarketingLink::query()->where('slug', $data['slug'])->exists()) {
            throw ValidationException::withMessages(['slug' => __('This link name is already in use.')]);
        }

        MarketingLink::query()->create([...$data, 'created_by' => $me->id]);

        return back()->with('status', 'link-created');
    }

    public function updateLink(Request $request, string $link): RedirectResponse
    {
        $this->marketer($request);
        $model = MarketingLink::query()->findOrFail($link);

        app(Entitlements::class)->ensureFeature('marketing_tools');
        $data = $this->linkData($request);
        if (MarketingLink::query()->where('slug', $data['slug'])->whereKeyNot($model->id)->exists()) {
            throw ValidationException::withMessages(['slug' => __('This link name is already in use.')]);
        }
        $model->update($data);

        return back()->with('status', 'link-updated');
    }

    public function linkActive(Request $request, string $link): RedirectResponse
    {
        $this->marketer($request);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        MarketingLink::query()->findOrFail($link)->update(['is_active' => $data['is_active']]);

        return back()->with('status', 'link-updated');
    }

    public function destroyLink(Request $request, string $link): RedirectResponse
    {
        $this->marketer($request);
        MarketingLink::query()->findOrFail($link)->delete();

        return back()->with('status', 'link-deleted');
    }

    public function updateTracking(Request $request): RedirectResponse
    {
        $this->marketer($request);
        $data = $request->validate([
            'ga_measurement_id' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,16}$/'],
            'meta_pixel_id' => ['nullable', 'string', 'regex:/^[0-9]{6,20}$/'],
        ]);

        // Adding an id needs the plan; clearing one never does.
        if (($data['ga_measurement_id'] ?? null) !== null || ($data['meta_pixel_id'] ?? null) !== null) {
            app(Entitlements::class)->ensureFeature('marketing_tools');
        }

        AcademySettings::current()->update([
            'ga_measurement_id' => $data['ga_measurement_id'] ?? null,
            'meta_pixel_id' => $data['meta_pixel_id'] ?? null,
        ]);

        return back()->with('status', 'tracking-saved');
    }

    /** The one-line bar along the top of the academy's site (free on every plan). */
    public function updateAnnouncement(Request $request): RedirectResponse
    {
        $this->marketer($request);
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:200'],
            'url' => ['nullable', 'string', 'max:500', 'regex:#^(https://|/)[^\s]*$#'],
            'until' => ['nullable', 'date', 'after:now'],
        ]);
        $text = trim((string) ($data['text'] ?? ''));

        AcademySettings::current()->update([
            'announcement_text' => $text === '' ? null : $text,
            'announcement_url' => $text === '' ? null : ($data['url'] ?? null),
            'announcement_until' => $text === '' ? null : ($data['until'] ?? null),
        ]);

        return back()->with('status', $text === '' ? 'announcement-removed' : 'announcement-saved');
    }

    private function marketer(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->authorizer->allowsEverywhere($me, 'marketing.manage'), 403);

        /** @var Membership $me */
        return $me;
    }

    /** @return array<string, mixed> */
    private function couponData(Request $request): array
    {
        $request->merge(['code' => Coupon::normalize((string) $request->input('code'))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_-]{3,32}$/'],
            'description' => ['nullable', 'string', 'max:200'],
            'kind' => ['required', Rule::in([Coupon::PERCENT, Coupon::FIXED])],
            // Percent: a whole number; fixed: an amount like a price (12.50).
            'value' => $request->input('kind') === Coupon::PERCENT
                ? ['required', 'integer', 'min:1', 'max:100']
                : ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'currency' => ['required_if:kind,fixed', 'nullable', 'string', 'regex:/^[A-Z]{3}$/'],
            'applies_to' => ['required', Rule::in(['all', 'course', 'bundle'])],
            'course_id' => ['required_if:applies_to,course', 'nullable', 'uuid'],
            'bundle_id' => ['required_if:applies_to,bundle', 'nullable', 'uuid'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_active' => ['boolean'],
        ]);

        // Ids from another academy are not visible here: 422, not a leak.
        if ($data['applies_to'] === 'course') {
            Course::query()->whereKey($data['course_id'])->exists() ?: throw ValidationException::withMessages(['course_id' => __('Choose a course.')]);
        }
        if ($data['applies_to'] === 'bundle') {
            Bundle::query()->whereKey($data['bundle_id'])->exists() ?: throw ValidationException::withMessages(['bundle_id' => __('Choose a bundle.')]);
        }

        return [
            ...$data,
            // Stored like prices: amount * 100 (see CourseController::update).
            'value' => $data['kind'] === Coupon::FIXED ? (int) round(((float) $data['value']) * 100) : (int) $data['value'],
            'currency' => $data['kind'] === Coupon::FIXED ? $data['currency'] : null,
            'course_id' => $data['applies_to'] === 'course' ? $data['course_id'] : null,
            'bundle_id' => $data['applies_to'] === 'bundle' ? $data['bundle_id'] : null,
            'is_active' => $data['is_active'] ?? true,
        ];
    }

    /** @return array<string, mixed> */
    private function linkData(Request $request): array
    {
        $request->merge(['slug' => strtolower(trim((string) $request->input('slug')))]);

        $data = $request->validate([
            'slug' => ['required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,39}$/'],
            'name' => ['required', 'string', 'max:120'],
            'target' => ['required', Rule::in(['home', 'course', 'bundle'])],
            'course_id' => ['required_if:target,course', 'nullable', 'uuid'],
            'bundle_id' => ['required_if:target,bundle', 'nullable', 'uuid'],
            'utm_source' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'utm_medium' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.-]+$/'],
            'utm_campaign' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_.-]+$/'],
        ]);

        if ($data['target'] === 'course') {
            Course::query()->whereKey($data['course_id'])->exists() ?: throw ValidationException::withMessages(['course_id' => __('Choose a course.')]);
        }
        if ($data['target'] === 'bundle') {
            Bundle::query()->whereKey($data['bundle_id'])->exists() ?: throw ValidationException::withMessages(['bundle_id' => __('Choose a bundle.')]);
        }

        return [
            ...$data,
            'course_id' => $data['target'] === 'course' ? $data['course_id'] : null,
            'bundle_id' => $data['target'] === 'bundle' ? $data['bundle_id'] : null,
        ];
    }
}
