<?php

declare(strict_types=1);

namespace Noerd\Mcp\Settings;

use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Mcp\Settings\Tools\DescribeSettingsTool;
use Noerd\Mcp\Settings\Tools\GetSettingsTool;
use Noerd\Mcp\Settings\Tools\UpdateSettingsTool;
use Noerd\Resources\ResourceContext;
use Noerd\Settings\SettingsRegistry;

/**
 * The generic MCP tools of settings, built on the SettingsGateway.
 */
final class SettingsTools
{
    public function __construct(
        private readonly SettingsRegistry $registry,
        private readonly McpTenantsService $mcpTenantsService,
    ) {}

    /**
     * @return list<Tool>
     */
    public function open(): array
    {
        $user = NoerdAuth::user();

        if ($user === null || $this->registry->openFor(ResourceContext::MCP) === [] || ! $this->mcpTenantsService->hasAny($user)) {
            return [];
        }

        return [new DescribeSettingsTool(), new GetSettingsTool(), new UpdateSettingsTool()];
    }

    /**
     * @param  list<string>  $keys
     * @return list<Tool>
     */
    public function for(array $keys, string $channel, int $tenantId): array
    {
        $open = array_values(array_intersect($this->registry->openFor($channel), $keys));

        return $open === [] ? [] : array_map(
            fn(DescribeSettingsTool|GetSettingsTool|UpdateSettingsTool $tool): Tool => $tool->onChannel($channel, $tenantId)->only($open),
            [new DescribeSettingsTool(), new GetSettingsTool(), new UpdateSettingsTool()],
        );
    }
}
