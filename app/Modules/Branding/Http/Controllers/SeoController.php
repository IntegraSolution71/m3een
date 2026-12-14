<?php

namespace App\Modules\Branding\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Branding\Models\Page;
use App\Modules\Courses\Models\Course;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\Tenancy\HostZone;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * robots.txt and sitemap.xml for each host. An academy's sitemap lists only
 * its own public pages, listed courses and public teachers (the academy's
 * scope applies to every query here); the admin console is never indexed.
 */
class SeoController extends Controller
{
    public function robots(Request $request): Response
    {
        $lines = match (HostZone::current()) {
            HostZone::Admin => ['User-agent: *', 'Disallow: /'],
            default => [
                'User-agent: *',
                'Disallow: /manage',
                'Disallow: /dashboard',
                'Disallow: /learn',
                'Disallow: /settings',
                'Disallow: /notifications',
                'Disallow: /orders',
                'Disallow: /exams',
                'Disallow: /live',
                '',
                'Sitemap: '.$request->getSchemeAndHttpHost().'/sitemap.xml',
            ],
        };

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(Request $request): Response
    {
        abort_if(HostZone::current() === HostZone::Admin, 404);
        $base = $request->getSchemeAndHttpHost();
        $urls = [['loc' => $base.'/', 'lastmod' => null]];

        if (HostZone::current() === HostZone::Tenant) {
            $urls[] = ['loc' => $base.'/courses', 'lastmod' => null];
            $urls[] = ['loc' => $base.'/teachers', 'lastmod' => null];

            Page::query()->where('status', 'published')->where('slug', '!=', 'home')
                ->get(['slug', 'updated_at'])->unique('slug')
                ->each(function (Page $p) use (&$urls, $base) {
                    $urls[] = ['loc' => $base.'/'.$p->slug, 'lastmod' => $p->updated_at];
                });

            Course::query()->listed()->orderByDesc('published_at')->limit(5000)->get(['slug', 'updated_at'])
                ->each(function (Course $c) use (&$urls, $base) {
                    $urls[] = ['loc' => $base.'/courses/'.rawurlencode($c->slug), 'lastmod' => $c->updated_at];
                });

            TeacherProfile::query()->where('is_public', true)->with('membership')->get()
                ->filter(fn (TeacherProfile $p) => $p->membership->isActive())
                ->each(function (TeacherProfile $p) use (&$urls, $base) {
                    $urls[] = ['loc' => $base.'/teachers/'.$p->id, 'lastmod' => $p->updated_at];
                });
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= '  <url><loc>'.htmlspecialchars($url['loc'], ENT_XML1).'</loc>'
                .($url['lastmod'] ? '<lastmod>'.$url['lastmod']->toDateString().'</lastmod>' : '')
                .'</url>'."\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
