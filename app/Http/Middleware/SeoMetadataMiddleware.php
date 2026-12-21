<?php

namespace App\Http\Middleware;

use App\Services\SeoMetadataService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves server-side SEO metadata per request, shares it with Blade views,
 * and sets X-Robots-Tag headers on HTML responses.
 */
class SeoMetadataMiddleware
{
    public function __construct(private readonly SeoMetadataService $seoService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $seo = $this->seoService->resolve($request);
        if (!empty($seo['locale'])) {
            app()->setLocale((string) $seo['locale']);
        }
        $request->attributes->set('seo', $seo);
        View::share('seo', $seo);

        /** @var Response $response */
        $response = $next($request);

        if (!empty($seo['robots']) && !$response->headers->has('X-Robots-Tag')) {
            $contentType = (string) $response->headers->get('Content-Type', '');
            if ($contentType === '' || str_contains($contentType, 'text/html')) {
                $response->headers->set('X-Robots-Tag', (string) $seo['robots']);
            }
        }

        return $response;
    }
}
