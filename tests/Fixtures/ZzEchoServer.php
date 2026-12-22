<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Zz Echo')]
#[Version('1.0.0')]
class ZzEchoServer extends Server
{
    protected array $tools = [
        ZzEchoTool::class,
        ZzFailTool::class,
    ];
}
