<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Mcp\Tools\Concerns\ActsForNoerdUser;
use Noerd\Models\NoerdTenant;

#[IsReadOnly]
class ListTenantsTool extends Tool
{
    use ActsForNoerdUser;

    protected string $name = 'list_tenants';

    protected string $description = 'Lists the companies (tenants) you work for. Every tool acts in the company marked as current; '
        . 'switch_tenant changes it — only when the user asks for another company.';

    public function handle(Request $request): Response
    {
        $user = NoerdAuth::user();

        if ($user === null) {
            return $this->forbidden();
        }

        $mcpTenantsService = app(McpTenantsService::class);
        $current = $mcpTenantsService->current($user);

        return $this->answer([
            'tenants' => $mcpTenantsService->memberships($user)
                ->map(fn(NoerdTenant $tenant): array => [
                    'id' => (int) $tenant->id,
                    'name' => $tenant->name,
                    'current' => (int) $tenant->id === $current,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
