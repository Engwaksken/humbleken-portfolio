<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves each page at one address in production: http and the www or non-www twin are
 * redirected to APP_URL, so search engines do not see up to four copies of the site.
 */
class RedirectToCanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $appUrl = rtrim((string) config('app.url'), '/');
        $appHost = (string) parse_url($appUrl, PHP_URL_HOST);

        $shouldRedirect = app()->isProduction()
            && $request->isMethodSafe()
            && str_starts_with($appUrl, 'https://')
            // Only the same site: a wrong APP_URL must never send visitors somewhere else.
            && $this->withoutWww($request->getHost()) === $this->withoutWww($appHost)
            && $request->getSchemeAndHttpHost() !== $appUrl;

        return $shouldRedirect
            ? redirect()->away($appUrl.$request->getRequestUri(), 301)
            : $next($request);
    }

    private function withoutWww(string $host): string
    {
        return preg_replace('/^www\./', '', strtolower($host));
    }
}
