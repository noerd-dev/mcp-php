<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Zz Twin')]
#[Version('1.0.0')]
class ZzTwinServer extends Server
{
    protected array $tools = [
        ZzTwinTool::class,
    ];
}
