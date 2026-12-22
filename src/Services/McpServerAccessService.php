<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Data\McpServerDefinition;
use Noerd\Mcp\Resources\ResourceTools;
use Noerd\Models\NoerdApp;
use Noerd\Models\NoerdUser;

/**
 * The module servers with an app the person may use in the selected tenant.
 */
class McpServerAccessService
{
    public function __construct(
        private readonly McpServerRegistryService $mcpServerRegistryService,
        private readonly ResourceTools $resourceTools,
    ) {}

    /**
     * @return list<McpServerDefinition>
     */
    public function available(): array
    {
        if (! NoerdAuth::user() instanceof NoerdUser) {
            return [];
        }

        return array_values(array_filter(
            $this->mcpServerRegistryService->all(),
            fn(McpServerDefinition $definition): bool => AccessHelper::canUseApp(...$definition->apps),
        ));
    }

    /**
     * The modules with a server of their own, then the other apps whose records the person reaches.
     *
     * @return list<array{key: string, label: string, description: ?string}>
     */
    public function modules(): array
    {
        if (TenantHelper::currentTenantId() === null) {
            return [];
        }

        $servers = $this->available();
        $described = array_merge(...array_map(fn(McpServerDefinition $definition): array => array_map(mb_strtoupper(...), $definition->apps), $servers));
        $apps = NoerdApp::query()->namedAny(array_diff($this->resourceTools->reachableApps(), $described))->get();

        return [
            ...array_map(fn(McpServerDefinition $definition): array => [
                'key' => $definition->key,
                'label' => __($definition->label),
                'description' => $definition->description === null ? null : __($definition->description),
            ], $servers),
            ...$apps->map(fn(NoerdApp $app): array => ['key' => (string) $app->name, 'label' => __((string) $app->title), 'description' => null])->sortBy('label')->values()->all(),
        ];
    }
}
