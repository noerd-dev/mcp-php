<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools\Dialogs;

use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Resources\Definition\ResourceDirectory;
use Noerd\Resources\DialogGateway;
use Noerd\Resources\ResourceContext;

/**
 * One MCP tool per dialog without a resource that the person may run ({@see DialogGateway::offers()}).
 */
final class DialogTools
{
    public function __construct(
        private readonly ResourceDirectory $resourceDirectory,
        private readonly DialogGateway $dialogGateway,
        private readonly McpTenantsService $mcpTenantsService,
    ) {}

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

        foreach (array_keys($this->resourceDirectory->standaloneDialogs()) as $name) {
            if ($this->dialogGateway->offers($name, $context)) {
                $tools[] = new StandaloneDialogTool($name);
            }
        }

        return $tools;
    }
}
