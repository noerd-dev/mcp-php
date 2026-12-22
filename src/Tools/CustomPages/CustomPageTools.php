<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools\CustomPages;

use Laravel\Mcp\Server\Tool;
use Noerd\CustomPages\CustomPageGateway;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Resources\ResourceContext;
use Noerd\Services\CustomPageDirectoryService;
use Throwable;

/**
 * One MCP tool per #[Tool] of every custom page that opens the channel ({@see CustomPageGateway::tools()}).
 */
final class CustomPageTools
{
    public function __construct(
        private readonly CustomPageDirectoryService $customPageDirectoryService,
        private readonly CustomPageGateway $customPageGateway,
        private readonly McpTenantsService $mcpTenantsService,
    ) {}

    public static function toolName(string $customKey, string $method): string
    {
        return "{$customKey}_{$method}";
    }

    /**
     * @return list<Tool>
     */
    public function open(): array
    {
        $user = NoerdAuth::user();
        $tenantId = $user === null ? null : $this->mcpTenantsService->current($user);

        if ($tenantId === null) {
            return [];
        }

        $context = new ResourceContext($tenantId, ResourceContext::MCP, user: $user);
        $tools = [];

        foreach (array_keys($this->customPageDirectoryService->all()) as $key) {
            try {
                $offered = $this->customPageGateway->tools($key, $context);
            } catch (Throwable) {
                continue;
            }

            foreach ($offered as $tool) {
                $tools[] = new CustomPageMethodTool($key, $tool->name);
            }
        }

        return $tools;
    }
}
