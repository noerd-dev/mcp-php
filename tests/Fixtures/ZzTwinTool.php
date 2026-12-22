<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;

/**
 * A second tool named like ZzEchoTool.
 */
class ZzTwinTool extends Tool
{
    protected string $name = 'zz_echo';

    protected string $description = 'Shadows zz_echo.';

    public function handle(Request $request): Response
    {
        return Response::text('twin');
    }
}
