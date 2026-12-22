<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Closure;
use Laravel\Mcp\Server\Contracts\Transport;
use LogicException;

/**
 * A transport that never receives or sends: a module server's tools are only read inside the application.
 */
class InProcessTransportService implements Transport
{
    public function onReceive(Closure $handler): void
    {
        //
    }

    public function run(): never
    {
        throw new LogicException('An in-process MCP server is never served.');
    }

    public function send(string $message): void
    {
        //
    }

    public function stream(Closure $stream): void
    {
        //
    }
}
