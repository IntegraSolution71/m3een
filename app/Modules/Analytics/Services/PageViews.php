<?php

namespace App\Modules\Analytics\Services;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * First-party visit counts: one number per page and day. No cookie, no
 * visitor id and no address is stored. Robots and the academy's own staff
 * previews are not counted. A failure here never breaks the page.
 */
class PageViews
{
    public const string HOME_ID = '00000000-0000-0000-0000-000000000000';

    private const string BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|curl|wget|python|headless/i';

    public function __construct(private readonly TenantContext $context) {}

    public function record(Request $request, string $subject, ?string $subjectId = null): void
    {
        $tenant = $this->context->tenant();
        if ($tenant === null || ! $request->isMethod('GET') || $request->header('X-Inertia-Partial-Data') !== null) {
            return;
        }

        $agent = (string) $request->userAgent();
        if ($agent === '' || preg_match(self::BOTS, $agent) === 1) {
            return;
        }

        try {
            DB::statement(
                'INSERT INTO page_views_daily (tenant_id, subject, subject_id, day, views) VALUES (?, ?, ?, ?, 1)
                 ON CONFLICT (tenant_id, subject, subject_id, day) DO UPDATE SET views = page_views_daily.views + 1',
                [$tenant->id, $subject, $subjectId ?? self::HOME_ID, now()->toDateString()],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
