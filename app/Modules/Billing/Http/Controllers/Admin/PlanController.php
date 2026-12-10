<?php

namespace App\Modules\Billing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Models\Addon;
use App\Modules\Billing\Models\AddonPrice;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\PlanEntitlement;
use App\Modules\Billing\Models\PlanPrice;
use App\Modules\Billing\Services\BillingSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * admin.m3een.io/billing/plans: the catalogue. Every price, limit,
 * feature, add-on and billing rule is edited here (platform.plans.manage)
 * and every change is in the audit log. A price change applies to the
 * next invoice; it never changes an invoice already issued.
 */
class PlanController extends Controller
{
    public function index(BillingSettings $settings): Response
    {
        abort_unless(Gate::any(['platform.plans.view', 'platform.plans.manage']), 403);

        return Inertia::render('admin/billing/plans', [
            'plans' => Plan::query()->with(['prices', 'entitlements'])->orderBy('sort_order')->get()->map(fn (Plan $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'tenantType' => $p->tenant_type,
                'isPublic' => $p->is_public,
                'isTrial' => $p->is_trial,
                'isCustom' => $p->is_custom,
                'status' => $p->status,
                'sortOrder' => $p->sort_order,
                'prices' => $p->prices->mapWithKeys(fn (PlanPrice $r) => [$r->currency.'.'.$r->interval => $r->is_active ? $r->amount_minor : null]),
                'entitlements' => $p->entitlementValues(),
            ]),
            'addons' => Addon::query()->with('prices')->orderBy('sort_order')->get()->map(fn (Addon $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'key' => $a->entitlement_key,
                'increment' => $a->increment,
                'planCodes' => $a->plan_codes,
                'maxQuantity' => $a->max_quantity,
                'status' => $a->status,
                'prices' => $a->prices->mapWithKeys(fn (AddonPrice $r) => [$r->currency.'.'.$r->interval => $r->amount_minor]),
            ]),
            'settings' => $settings->all(),
            'entitlementKeys' => self::entitlementKeys(),
            'canManage' => Gate::allows('platform.plans.manage'),
        ]);
    }

    /** @return list<array{key: string, type: string, unit: string|null}> */
    private static function entitlementKeys(): array
    {
        $keys = [];
        /** @var array<string, array{type: string, unit?: string}> $definitions */
        $definitions = config('m3een.entitlements');
        foreach ($definitions as $key => $definition) {
            $keys[] = ['key' => $key, 'type' => $definition['type'], 'unit' => $definition['unit'] ?? null];
        }

        return $keys;
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('platform.plans.manage'), 403);
        $data = $request->validate([
            'code' => ['required', 'regex:/^[a-z0-9_]{2,32}$/', Rule::unique('plans', 'code')],
            'name.ar' => ['required', 'string', 'max:80'],
            'name.en' => ['required', 'string', 'max:80'],
        ]);

        DB::transaction(function () use ($data) {
            $plan = Plan::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'is_public' => false,
                'sort_order' => (int) Plan::query()->max('sort_order') + 10,
            ]);
            foreach (array_keys(config('m3een.entitlements')) as $key) {
                PlanEntitlement::query()->create(['plan_id' => $plan->id, 'key' => $key, 'value' => 0]);
            }
        });

        return back();
    }

    public function update(Request $request, string $plan, BillingSettings $settings): RedirectResponse
    {
        abort_unless(Gate::allows('platform.plans.manage'), 403);
        $model = Plan::query()->whereKey($plan)->firstOrFail();
        $keys = array_keys(config('m3een.entitlements'));

        $data = $request->validate([
            'name.ar' => ['required', 'string', 'max:80'],
            'name.en' => ['required', 'string', 'max:80'],
            'tenant_type' => ['nullable', Rule::in(['individual', 'institution'])],
            'is_public' => ['boolean'],
            'is_custom' => ['boolean'],
            'status' => ['required', Rule::in(['active', 'archived'])],
            'sort_order' => ['integer', 'min:0', 'max:9999'],
            // Prices in minor units; null removes the price for that interval.
            'prices' => ['array'],
            'prices.month' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'prices.year' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'entitlements' => ['array'],
            'entitlements.*' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);

        if ($model->is_trial && ($data['status'] ?? 'active') !== 'active') {
            return back()->withErrors(['status' => __('The trial plan cannot be archived.')]);
        }

        DB::transaction(function () use ($model, $data, $keys, $settings) {
            $model->update([
                'name' => $data['name'],
                'tenant_type' => $data['tenant_type'] ?? null,
                'is_public' => (bool) ($data['is_public'] ?? $model->is_public),
                'is_custom' => (bool) ($data['is_custom'] ?? $model->is_custom),
                'status' => $data['status'],
                'sort_order' => (int) ($data['sort_order'] ?? $model->sort_order),
            ]);

            $currency = $settings->currency();
            foreach (['month', 'year'] as $interval) {
                if (! array_key_exists($interval, $data['prices'] ?? [])) {
                    continue;
                }
                $amount = $data['prices'][$interval];
                $row = PlanPrice::query()->firstOrNew(['plan_id' => $model->id, 'currency' => $currency, 'interval' => $interval]);
                if ($amount === null) {
                    if ($row->exists) {
                        $row->update(['is_active' => false]);
                    }

                    continue;
                }
                $row->fill(['amount_minor' => $amount, 'is_active' => true])->save();
            }

            foreach ($data['entitlements'] ?? [] as $key => $value) {
                if (! in_array($key, $keys, true)) {
                    continue;
                }
                if (config("m3een.entitlements.{$key}.type") === 'feature') {
                    $value = $value ? 1 : 0;
                }
                PlanEntitlement::query()->updateOrCreate(['plan_id' => $model->id, 'key' => $key], ['value' => $value]);
            }
        });

        return back();
    }

    public function updateAddon(Request $request, string $addon, BillingSettings $settings): RedirectResponse
    {
        abort_unless(Gate::allows('platform.plans.manage'), 403);
        $model = Addon::query()->findOrFail($addon);

        $data = $request->validate([
            'name.ar' => ['required', 'string', 'max:80'],
            'name.en' => ['required', 'string', 'max:80'],
            'increment' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'plan_codes' => ['array'],
            'plan_codes.*' => ['string', Rule::exists('plans', 'code')],
            'max_quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'status' => ['required', Rule::in(['active', 'archived'])],
            'prices.month' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'prices.year' => ['required', 'integer', 'min:0', 'max:100000000000'],
        ]);

        DB::transaction(function () use ($model, $data, $settings) {
            $model->update([
                'name' => $data['name'],
                'increment' => $data['increment'],
                'plan_codes' => array_values($data['plan_codes'] ?? []),
                'max_quantity' => $data['max_quantity'],
                'status' => $data['status'],
            ]);
            foreach (['month', 'year'] as $interval) {
                AddonPrice::query()->updateOrCreate(
                    ['addon_id' => $model->id, 'currency' => $settings->currency(), 'interval' => $interval],
                    ['amount_minor' => $data['prices'][$interval]],
                );
            }
        });

        return back();
    }

    public function updateSettings(Request $request, BillingSettings $settings): RedirectResponse
    {
        abort_unless(Gate::allows('platform.plans.manage'), 403);

        $data = $request->validate([
            'trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'read_only_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'renewal_notice_days' => ['required', 'integer', 'min:0', 'max:60'],
            'invoice_due_days' => ['required', 'integer', 'min:0', 'max:120'],
            'limit_warning_percent' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        foreach ($data as $key => $value) {
            $settings->set($key, (int) $value, $request->user()->id);
        }

        return back();
    }
}
