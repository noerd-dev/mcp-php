<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests;

use Laravel\Mcp\Server\McpServiceProvider;
use Laravel\Passport\PassportServiceProvider;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Testing\ModuleTestCase;

abstract class TestCase extends ModuleTestCase
{
    protected array $moduleProviders = [NoerdMcpServiceProvider::class];

    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class, PassportServiceProvider::class, ...parent::getPackageProviders($app)];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // A server may switch MCP off by its environment.
        $app['config']->set('noerd-mcp.enabled', true);
    }
}
