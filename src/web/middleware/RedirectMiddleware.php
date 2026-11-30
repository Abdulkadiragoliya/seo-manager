<?php

declare(strict_types=1);

namespace abdulkadir\seomanager\web\middleware;

use abdulkadir\seomanager\Plugin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * High-performance frontend middleware for handling redirects and tracking 404s.
 */
class RedirectMiddleware
{
    /**
     * Handle incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $uri = $request->getRequestUri();
        $path = '/' . ltrim($request->getPathInfo(), '/');

        // Skip CP requests and internal assets
        if (str_starts_with($path, '/admin') || str_starts_with($path, '/cpresources')) {
            return $next($request);
        }

        // 1. Check Redirects upfront (Short links and active redirect rules)
        try {
            $settings = Plugin::getInstance()->getSettings();
            if ($settings->enableRedirects) {
                $match = Plugin::getInstance()->redirects->resolve($uri);
                if ($match) {
                    return redirect($match['destination'], $match['statusCode']);
                }
            }
        } catch (Throwable) {
            // Ignore and let standard request proceed
        }

        /** @var Response $response */
        $response = $next($request);

        // 2. Track 404s
        if ($response->getStatusCode() === 404) {
            try {
                // Double check if redirect can resolve or log to 404 monitor
                $match = Plugin::getInstance()->redirects->resolve($uri);
                if ($match) {
                    return redirect($match['destination'], $match['statusCode']);
                }

                Plugin::getInstance()->notFound->logNotFound(
                    $uri,
                    $request->headers->get('referer'),
                    $request->userAgent(),
                    $request->ip()
                );
            } catch (Throwable) {
                // Ignore
            }
        }

        return $response;
    }
}
