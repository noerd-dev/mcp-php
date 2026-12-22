<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\Server\Tool;
use Noerd\CustomPages\CustomPage;
use Noerd\CustomPages\CustomPageTool;
use Noerd\Data\ChannelCall;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\Tenancy;
use Noerd\Mcp\Contracts\McpAccess;
use Noerd\Mcp\Data\McpServerDefinition;
use Noerd\Mcp\Data\McpToolset;
use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Mcp\Resources\ResourceTools;
use Noerd\Mcp\Resources\Tools\DescribeResourceTool;
use Noerd\Mcp\Resources\Tools\ListOptionsTool;
use Noerd\Mcp\Resources\Tools\PreviewRecordTool;
use Noerd\Mcp\Settings\Tools\DescribeSettingsTool;
use Noerd\Mcp\Settings\Tools\GetSettingsTool;
use Noerd\Mcp\Settings\Tools\UpdateSettingsTool;
use Noerd\Mcp\Tools\CustomPages\CustomPageMethodTool;
use Noerd\Mcp\Tools\CustomPages\CustomPageTools;
use Noerd\Mcp\Tools\Dialogs\StandaloneDialogTool;
use Noerd\Mcp\Tools\ListTenantsTool;
use Noerd\Mcp\Tools\SwitchTenantTool;
use Noerd\Models\NoerdUser;
use Noerd\Resources\Dialog;
use Noerd\Resources\Operation;
use Noerd\Resources\Resource;
use Noerd\Resources\ResourceAction;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceLookup;
use Noerd\Resources\ResourceRegistry;
use Noerd\Services\ChannelCatalogService;
use Noerd\Services\CustomPageDirectoryService;
use Noerd\Settings\SettingsRegistry;

/**
 * The MCP calls `noerd:channels` lists: the tools of {@see ResourceTools}, of the custom pages and those of {@see McpToolsService::forUser()}.
 */
final class McpChannelCallsService
{
    public function __construct(
        private readonly McpToolsService $mcpToolsService,
        private readonly McpServerRegistryService $mcpServerRegistryService,
        private readonly McpTenantsService $mcpTenantsService,
    ) {}

    public static function toolName(Resource $resource, Operation|ResourceAction|ResourceLookup $what): string
    {
        if ($what instanceof ResourceAction || $what instanceof ResourceLookup) {
            return $what->name;
        }

        return $what === Operation::List ? 'list_' . $resource->plural() : $what->value . '_' . $resource->key();
    }

    public function register(ChannelCatalogService $channelCatalogService): void
    {
        $channelCatalogService->name(ResourceContext::MCP, self::toolName(...));
        $channelCatalogService->nameCustom(ResourceContext::MCP, fn(CustomPage $custom, CustomPageTool $tool): string => CustomPageTools::toolName($custom::key(), $tool->name));
        $channelCatalogService->nameDialog(ResourceContext::MCP, fn(Dialog $dialog): string => $dialog::name());
        $channelCatalogService->extend(ResourceContext::MCP, fn(?NoerdUser $user, ?int $tenantId): array => $this->calls($user, $tenantId));
        $channelCatalogService->restrict(ResourceContext::MCP, $this->allows(...));
    }

    /**
     * @return list<ChannelCall>
     */
    public function calls(?NoerdUser $user, ?int $tenantId): array
    {
        return $user === null
            ? [...$this->describeCalls($this->everyDescribingTool()), ...$this->toolCalls($this->everyTool()), ...$this->settingsCalls(null)]
            : $this->actingAs($user, $tenantId, function () use ($user): array {
                $tools = $this->toolsOf($this->mcpToolsService->forUser());

                return [...$this->describeCalls($tools), ...$this->toolCalls($tools), ...$this->settingsCalls($user)];
            });
    }

    /**
     * @return list<ChannelCall>
     */
    public function agentSettingsCalls(?NoerdUser $user, ?int $tenantId): array
    {
        return $user === null
            ? $this->settingsCalls(null, ResourceContext::AGENT)
            : $this->actingAs($user, $tenantId, fn(): array => $this->settingsCalls($user, ResourceContext::AGENT));
    }

    /**
     * The tools of the module servers were narrowed by forUser() already.
     */
    private function reads(ChannelCall $call): bool
    {
        if ($call->custom !== null) {
            return app(CustomPageDirectoryService::class)->get($call->custom)->tools()[$call->name]->readOnly ?? false;
        }

        return ! in_array($call->kind, ['create', 'update', 'delete', 'action', 'dialog'], true);
    }

    /**
     * The company switch stays whatever the permissions say.
     */
    private function allows(ChannelCall $call, NoerdUser $user, int $tenantId): bool
    {
        if (in_array($call->call, ['list_tenants', 'switch_tenant'], true)) {
            return true;
        }

        return match (app(McpAccess::class)->levelFor($user, $tenantId)) {
            McpAccessLevel::Write => true,
            McpAccessLevel::Read => $this->reads($call),
            McpAccessLevel::None => false,
        };
    }

    /**
     * @param  list<Tool>  $tools
     * @return list<ChannelCall>
     */
    private function describeCalls(array $tools): array
    {
        $byName = [];

        foreach (app(ResourceRegistry::class)->all() as $resource) {
            $byName['describe_' . $resource->plural()] = [$resource, 'describe'];
            $byName['list_' . $resource->key() . '_options'] = [$resource, 'options'];
            $byName['preview_' . $resource->key()] = [$resource, 'preview'];
        }

        $calls = [];

        foreach ($tools as $tool) {
            $about = $tool instanceof DescribeResourceTool || $tool instanceof ListOptionsTool || $tool instanceof PreviewRecordTool;
            [$resource, $name] = $about ? ($byName[$tool->name()] ?? [null, null]) : [null, null];

            if ($resource !== null) {
                $calls[] = new ChannelCall(ResourceContext::MCP, $tool->name(), $resource->key(), $name, $name, $tool->description());
            }
        }

        return $calls;
    }

    /**
     * @return list<Tool>
     */
    private function everyDescribingTool(): array
    {
        $tools = [];

        foreach (app(ResourceRegistry::class)->all() as $resource) {
            if ($resource->opensChannel(ResourceContext::MCP)) {
                array_push($tools, ...app(ResourceTools::class)->aboutForm($resource), ...[new DescribeResourceTool($resource->key())]);
            }
        }

        return $tools;
    }

    /**
     * @param  list<Tool>  $tools
     * @return list<ChannelCall>
     */
    private function toolCalls(array $tools): array
    {
        $servers = $this->serverOfTools();

        return array_values(array_map(
            fn(Tool $tool): ChannelCall => new ChannelCall(
                ResourceContext::MCP,
                $tool->name(),
                null,
                'tool',
                $tool->name(),
                $tool->description(),
                owner: $servers[$tool->name()]->serverClass ?? $tool::class,
                apps: $servers[$tool->name()]->apps ?? [],
            ),
            array_filter($tools, fn(Tool $tool): bool => ! str_starts_with($tool::class, 'Noerd\\Mcp\\Resources\\Tools\\')
                && ! $tool instanceof CustomPageMethodTool
                && ! $tool instanceof StandaloneDialogTool
                && ! $tool instanceof GetSettingsTool
                && ! $tool instanceof UpdateSettingsTool),
        ));
    }

    /**
     * @return array<string, McpServerDefinition>
     */
    private function serverOfTools(): array
    {
        $servers = [];

        foreach ($this->mcpServerRegistryService->all() as $definition) {
            foreach ($this->mcpToolsService->serverTools($definition) as $tool) {
                $servers[$tool->name()] = $definition;
            }
        }

        return $servers;
    }

    /**
     * @return list<ChannelCall>
     */
    private function settingsCalls(?NoerdUser $user, string $channel = ResourceContext::MCP): array
    {
        if ($user !== null && ! $this->mcpTenantsService->hasAny($user)) {
            return [];
        }

        $registry = app(SettingsRegistry::class);
        $calls = [];

        foreach ($registry->openFor($channel) as $key) {
            foreach (['get' => false, 'update' => true] as $name => $write) {
                if ($user === null || $registry->get($key)->permitted($write, $user)) {
                    $calls[] = new ChannelCall($channel, "{$name}_settings", null, $name, $name, settings: $key, owner: $registry->get($key)::class);
                }
            }
        }

        return $calls;
    }

    /**
     * @return list<Tool>
     */
    private function everyTool(): array
    {
        $tools = [];

        foreach ($this->mcpServerRegistryService->all() as $definition) {
            array_push($tools, ...$this->mcpToolsService->serverTools($definition));
        }

        if (app(SettingsRegistry::class)->openFor(ResourceContext::MCP) !== []) {
            $tools[] = new DescribeSettingsTool();
        }

        return Tenancy::multiple() && ($tools !== [] || $this->everyDescribingTool() !== [])
            ? [app(ListTenantsTool::class), app(SwitchTenantTool::class), ...$tools]
            : $tools;
    }

    /**
     * @return list<Tool>
     */
    private function toolsOf(McpToolset $toolset): array
    {
        return [...$toolset->tools, ...$toolset->catalog];
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $work
     * @return TReturn
     */
    private function actingAs(NoerdUser $user, ?int $tenantId, Closure $work): mixed
    {
        $guard = NoerdAuth::guard();
        $before = $guard->user();
        $guard->setUser($user);

        try {
            return $tenantId === null ? $work() : $this->mcpTenantsService->run($tenantId, $work);
        } finally {
            $before instanceof Authenticatable ? $guard->setUser($before) : $guard->forgetUser();
        }
    }
}
