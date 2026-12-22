<?php

declare(strict_types=1);

namespace Noerd\Mcp\Helpers;

use Illuminate\Routing\Route;
use Laravel\Mcp\Facades\Mcp;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Mcp\Http\Middleware\AuthenticateMcpUser;
use Noerd\Mcp\Http\Middleware\EnsureMcpEnabled;
use Noerd\Mcp\Http\Middleware\LogMcpRequest;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Mcp\Servers\NoerdMcpServer;

/**
 * The MCP endpoint `/mcp` and its middleware chain: switch, rate limit, token, access log, the person in their tenant.
 */
final class McpRoutes
{
    public const PATH = 'mcp';

    public const NAME = 'noerd-mcp.endpoint';

    public static function endpoint(): Route
    {
        return Mcp::web(self::PATH, NoerdMcpServer::class)
            ->middleware([
                EnsureMcpEnabled::ALIAS,
                'throttle:' . NoerdMcpServiceProvider::RATE_LIMITER,
                AuthenticateMcpUser::class,
                LogMcpRequest::class,
                ActAsNoerdUser::class,
            ])
            ->name(self::NAME);
    }

    public static function url(): string
    {
        return url(self::PATH);
    }
}
