<?php

declare(strict_types=1);

namespace Noerd\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Noerd\Mcp\Helpers\McpFeature;
use Symfony\Component\HttpFoundation\Response;

class EnsureMcpEnabled
{
    public const ALIAS = 'noerd-mcp.enabled';

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(McpFeature::enabled(), 404);

        return $next($request);
    }
}
