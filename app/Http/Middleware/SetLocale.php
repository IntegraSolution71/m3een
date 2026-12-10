<?php

namespace App\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Arabic first. The language comes from, in order: an explicit choice in
 * this session, the person's saved preference, the academy's default
 * language, then APP_LOCALE (ar).
 */
class SetLocale
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $supported = config('m3een.locales');

        $candidates = [
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->user()?->locale,
            $this->context->tenant()?->default_locale,
            config('app.locale'),
        ];

        foreach ($candidates as $locale) {
            if (is_string($locale) && in_array($locale, $supported, true)) {
                app()->setLocale($locale);
                break;
            }
        }

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}
