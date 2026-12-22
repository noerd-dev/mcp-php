<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Noerd\Mcp\Resources\ResourceTools;

/**
 * Offers the record tools directly, so a test calls them by name.
 */
#[Name('Zz Records')]
#[Version('1.0.0')]
class ZzRecordServer extends Server
{
    /** @var list<string> */
    public static array $types = ['zz_mcp_note'];

    protected function boot(): void
    {
        $this->tools = [...$this->tools, ...app(ResourceTools::class)->for(self::$types)];
    }
}
