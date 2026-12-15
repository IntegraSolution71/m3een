<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Marketing\Models\MarketingLink;
use App\Modules\Payments\Services\CheckoutService;
use App\Modules\People\Services\Guardians;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Buy" on a course or bundle page: creates the order and sends the
 * student to the academy's gateway's hosted payment page. Someone with
 * an M3een account who is not yet in the academy joins as a student.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly TenantContext $context,
        private readonly Guardians $guardians,
    ) {}

    public function course(Request $request, string $slug, MembershipService $memberships): Response
    {
        $course = Course::query()->where('slug', $slug)->firstOrFail();
        abort_unless($course->isOpenToVisitors(), 404);

        return $this->start($request, $course, $memberships);
    }

    public function bundle(Request $request, string $slug, MembershipService $memberships): Response
    {
        $bundle = Bundle::query()->published()->where('slug', $slug)->firstOrFail();

        return $this->start($request, $bundle, $memberships);
    }

    private function start(Request $request, Course|Bundle $item, MembershipService $memberships): Response
    {
        $data = $request->validate([
            'provider' => ['nullable', 'string', 'in:paymob,fawry,stripe,paypal,manual'],
            'coupon' => ['nullable', 'string', 'max:32'],
            // A parent buying for a linked child: the child's membership id.
            'for' => ['nullable', 'uuid'],
        ]);

        $payer = null;
        if (($data['for'] ?? null) !== null) {
            $payer = $this->context->membershipFor($request->user()->id) ?? abort(403);
            $child = Membership::query()->whereKey($data['for'])->first();
            abort_unless($child !== null && $this->guardians->isParentOf($payer, $child), 403);
            $me = $child;
        } else {
            $me = DB::transaction(fn () => $this->context->membershipFor($request->user()->id) ?? $memberships->joinAsStudent($request->user()));
        }
        $link = $request->cookie(MarketingLink::COOKIE);
        $order = $this->checkout->start(
            $me,
            $item,
            $data['provider'] ?? null,
            App::getLocale(),
            $data['coupon'] ?? null,
            is_string($link) && Str::isUuid($link) ? $link : null,
            $payer,
        );

        // A coupon that covered the whole price: enrolled already.
        if ($order === null) {
            return $payer !== null
                ? redirect()->route('children.show', $me->id)->with('status', 'enrolled-with-coupon')
                : redirect()->route('learn.index')->with('status', 'enrolled-with-coupon');
        }

        // The hosted page is on the gateway's own site.
        return Inertia::location((string) $order->checkout_url);
    }
}
