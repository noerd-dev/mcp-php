<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Noerd\Mcp\Settings\Tools\DescribeSettingsTool;
use Noerd\Mcp\Settings\Tools\GetSettingsTool;
use Noerd\Mcp\Settings\Tools\UpdateSettingsTool;

/**
 * Offers the settings tools directly, so a test calls them by name.
 */
#[Name('Zz Settings')]
#[Version('1.0.0')]
class ZzSettingsServer extends Server
{
    protected function boot(): void
    {
        $this->tools = [...$this->tools, new DescribeSettingsTool(), new GetSettingsTool(), new UpdateSettingsTool()];
    }
}
