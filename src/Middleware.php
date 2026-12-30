<?php

declare(strict_types=1);

namespace ScraperCheck\Laravel;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Vite;
use ScraperCheck\Request as Visit;
use ScraperCheck\ScraperCheck;

/**
 * In the "web" group by itself. A route that is for programs: ->withoutMiddleware(ScraperCheck\Laravel\Middleware::class)
 */
final class Middleware
{
    public const ASKING = 'scraper-check.asking';

    public function __construct(private readonly ScraperCheck $check)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $answer = $this->check->check(new Visit(
            $request->getMethod(),
            $request->getRequestUri(),
            $request->isSecure(),
            (string) $request->ip(),        // these two follow Laravel's trusted proxies
            $request->headers->all(),
            $request->getBaseUrl(),
            $request->route()?->uri(),
            static fn (int $most): string => substr((string) $request->getContent(), 0, $most),
            $request,
            (string) Vite::cspNonce(),
        ));
        if ($answer === null) {
            return $next($request);
        }
        if ($answer->asking && $request->headers->has('X-Inertia')) {
            // Inertia fetched this for a link. The check has to be a page of its own, so the browser is told to open it itself.
            return new Response('', 409, ['X-Inertia-Location' => $request->fullUrl(), 'Cache-Control' => 'no-store, private']);
        }
        $request->attributes->set(self::ASKING, $answer->asking);
        $response = new Response($answer->body, $answer->status);
        foreach ($answer->headers as [$name, $value]) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
