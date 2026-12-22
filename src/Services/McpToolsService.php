<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use LogicException;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\Tenancy;
use Noerd\Mcp\Contracts\McpAccess;
use Noerd\Mcp\Data\McpServerDefinition;
use Noerd\Mcp\Data\McpToolset;
use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Mcp\Resources\ResourceTools;
use Noerd\Mcp\Settings\SettingsTools;
use Noerd\Mcp\Tools\CustomPages\CustomPageTools;
use Noerd\Mcp\Tools\Dialogs\DialogTools;
use Noerd\Mcp\Tools\ListTenantsTool;
use Noerd\Mcp\Tools\SwitchTenantTool;

/**
 * The tools MCP offers the signed-in person: the catalog of resources, settings and custom pages, and the tools of the module servers in {@see McpServerAccessService::available()}; tenants come from {@see McpTenantsService}.
 */
class McpToolsService
{
    /** The tools laravel/mcp puts in front of the catalog. */
    public const array RESERVED_NAMES = ['search_tools', 'execute_tools'];

    public function __construct(
        private readonly McpServerAccessService $mcpServerAccessService,
        private readonly ResourceTools $resourceTools,
        private readonly SettingsTools $settingsTools,
        private readonly CustomPageTools $customPageTools,
        private readonly DialogTools $dialogTools,
        private readonly McpTenantsService $mcpTenantsService,
    ) {}

    public function forUser(): McpToolset
    {
        $user = NoerdAuth::user();
        $level = $this->accessLevel();
        $tools = [];
        $catalog = $this->permitted($level, [...$this->resourceTools->open(), ...$this->settingsTools->open(), ...$this->customPageTools->open(), ...$this->dialogTools->open()]);
        $instructions = [];

        foreach ($this->mcpServerAccessService->available() as $definition) {
            $server = $this->boot($definition);
            $offered = 0;
            $kept = 0;

            foreach ($this->configuredTools($server) as $key => $entry) {
                $instances = $this->instances($key === ToolSearch::class ? (array) $entry : [$entry]);
                $permitted = $this->permitted($level, $instances);
                $offered += count($instances);
                $kept += count($permitted);

                if ($key === ToolSearch::class) {
                    array_push($catalog, ...$permitted);
                } else {
                    array_push($tools, ...$permitted);
                }
            }

            $serverInstructions = mb_trim($server->createContext()->instructions);

            if ($serverInstructions !== '' && ($kept > 0 || $offered === 0)) {
                $instructions[__($definition->label)] = $serverInstructions;
            }
        }

        $offersAnything = $tools !== [] || $catalog !== [] || $level !== McpAccessLevel::Write;

        if ($user !== null && $offersAnything && Tenancy::multiple() && $this->mcpTenantsService->hasAny($user)) {
            array_unshift($tools, app(ListTenantsTool::class), app(SwitchTenantTool::class));
        }

        $seen = array_fill_keys(self::RESERVED_NAMES, true);
        $tools = $this->withoutDuplicates($tools, $seen);
        $catalog = $this->withoutDuplicates($catalog, $seen);

        return new McpToolset($tools, $catalog, $instructions);
    }

    /**
     * How far the signed-in person may use MCP in the tenant a call would act in.
     */
    public function accessLevel(): McpAccessLevel
    {
        $user = NoerdAuth::user();
        $tenantId = $user === null ? null : $this->mcpTenantsService->current($user);

        return $tenantId === null ? McpAccessLevel::Write : app(McpAccess::class)->levelFor($user, $tenantId);
    }

    /**
     * @return list<Tool>
     */
    public function serverTools(McpServerDefinition $definition): array
    {
        $tools = [];

        foreach ($this->configuredTools($this->boot($definition)) as $key => $entry) {
            array_push($tools, ...$this->instances($key === ToolSearch::class ? (array) $entry : [$entry]));
        }

        return $tools;
    }

    /**
     * A person who may only read gets the tools marked read-only alone.
     *
     * @param  list<Tool>  $tools
     * @return list<Tool>
     */
    private function permitted(McpAccessLevel $level, array $tools): array
    {
        return match ($level) {
            McpAccessLevel::Write => $tools,
            McpAccessLevel::Read => array_values(array_filter($tools, fn(Tool $tool): bool => ($tool->annotations()['readOnlyHint'] ?? false) === true)),
            McpAccessLevel::None => [],
        };
    }

    private function boot(McpServerDefinition $definition): Server
    {
        /** @var Server $server */
        $server = app()->make($definition->serverClass, ['transport' => new InProcessTransportService()]);

        $server->start();

        return $server;
    }

    /**
     * laravel/mcp offers no public accessor; its own test client reads the property the same way.
     *
     * @return array<int|string, mixed>
     */
    private function configuredTools(Server $server): array
    {
        return (fn(): array => $this->tools)->call($server);
    }

    /**
     * @param  array<int, mixed>  $entries
     * @return list<Tool>
     */
    private function instances(array $entries): array
    {
        $tools = [];

        foreach ($entries as $entry) {
            $tool = is_string($entry) ? app($entry) : $entry;

            if ($tool instanceof Tool) {
                $tools[] = $tool;
            }
        }

        return $tools;
    }

    /**
     * Two tools of one name would shadow each other in the client: the first one stays, the others are reported, so one module never takes the endpoint down.
     *
     * @param  list<Tool>  $tools
     * @param  array<string, true>  $seen
     * @return list<Tool>
     */
    private function withoutDuplicates(array $tools, array &$seen): array
    {
        $kept = [];

        foreach ($tools as $tool) {
            if (isset($seen[$tool->name()])) {
                report(new LogicException("MCP offers two tools named [{$tool->name()}]: the second, " . $tool::class . ', is left out.'));

                continue;
            }

            $seen[$tool->name()] = true;
            $kept[] = $tool;
        }

        return $kept;
    }
}
