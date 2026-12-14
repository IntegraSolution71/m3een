<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\PlanPrice;
use App\Modules\Platform\Services\PlatformSettings;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The M3een website on app.m3een.io: what M3een is, its plans and the
 * academies that chose to be shown. Plans come from the staff-edited
 * catalogue; prices appear only once staff turn on public pricing, so
 * draft prices never reach visitors. The showcase reads academies through
 * a SECURITY DEFINER function that returns public facts only.
 */
class WelcomeController extends Controller
{
    public function __invoke(PlatformSettings $settings): Response
    {
        $showPrices = (bool) $settings->get('public_pricing');
        $locale = app()->getLocale();

        $plans = Plan::query()
            ->where('status', 'active')
            ->where('is_public', true)
            ->where('is_trial', false)
            ->with(['prices', 'entitlements'])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Plan $plan) => [
                'code' => $plan->code,
                'name' => $plan->label($locale),
                'description' => $plan->description[$locale] ?? $plan->description['en'] ?? null,
                'custom' => $plan->is_custom,
                'prices' => $showPrices && ! $plan->is_custom ? $plan->prices
                    ->filter(fn (PlanPrice $p) => $p->is_active)
                    ->map(fn (PlanPrice $p) => ['interval' => $p->interval, 'currency' => $p->currency, 'amount_minor' => $p->amount_minor])
                    ->values()->all() : [],
                'limits' => $plan->entitlementValues(),
            ])->values();

        $trial = Plan::query()->where('is_trial', true)->where('status', 'active')->with('entitlements')->first();

        return Inertia::render('welcome', [
            'plans' => $plans,
            'showPrices' => $showPrices,
            'hasTrial' => $trial !== null,
            'signupsOpen' => (bool) $settings->get('signups_open'),
            'showcase' => collect(DB::select('SELECT * FROM m3een_public_showcase(?)', [8]))
                ->map(fn (\stdClass $a) => [
                    'name' => $a->name,
                    'type' => $a->type,
                    'tagline' => $a->tagline,
                    'color' => $a->primary_color,
                    'courses' => (int) $a->courses,
                    'url' => (parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https').'://'.$a->slug.'.'.config('m3een.root_domain'),
                ])->values(),
        ]);
    }
}
