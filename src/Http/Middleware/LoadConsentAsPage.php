<?php

declare(strict_types=1);

namespace Noerd\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The sign-in leads to the consent by an Inertia visit, which cannot follow the redirect to a client already allowed.
 */
final class LoadConsentAsPage
{
    public function handle(Request $request, Closure $next): Response
    {
        return $request->header('X-Inertia') ? Inertia::location($request->fullUrl()) : $next($request);
    }
}
