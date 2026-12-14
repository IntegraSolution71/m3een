<?php

namespace App\Modules\Marketing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Marketing\Models\MarketingLink;
use Illuminate\Http\RedirectResponse;

/**
 * /go/{slug} on an academy's host: counts the click, remembers the link for
 * 30 days (cookie, read when the visitor buys), and sends the visitor to the
 * page with the link's UTM values. An unknown or paused link goes home.
 */
class GoController extends Controller
{
    public function __invoke(string $slug): RedirectResponse
    {
        $link = MarketingLink::query()->where('slug', strtolower($slug))->where('is_active', true)->first();
        if ($link === null) {
            return redirect('/');
        }

        // A plain UPDATE: a click is not an audited change.
        MarketingLink::query()->whereKey($link->id)->increment('clicks');

        $path = match ($link->target) {
            'course' => ($s = Course::query()->whereKey($link->course_id)->value('slug')) ? '/courses/'.$s : '/',
            'bundle' => ($s = Bundle::query()->whereKey($link->bundle_id)->value('slug')) ? '/bundles/'.$s : '/',
            default => '/',
        };
        $query = http_build_query($link->utm());

        return redirect($path.($query !== '' ? '?'.$query : ''))
            ->withCookie(cookie(MarketingLink::COOKIE, $link->id, 60 * 24 * 30, sameSite: 'lax'));
    }
}
