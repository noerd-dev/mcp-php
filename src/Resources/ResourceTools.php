<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources;

use Illuminate\Support\Collection;
use InvalidArgumentException;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Resources\Tools\CreateRecordTool;
use Noerd\Mcp\Resources\Tools\DeleteRecordTool;
use Noerd\Mcp\Resources\Tools\DescribeResourceTool;
use Noerd\Mcp\Resources\Tools\GetRecordTool;
use Noerd\Mcp\Resources\Tools\ListOptionsTool;
use Noerd\Mcp\Resources\Tools\ListRecordsTool;
use Noerd\Mcp\Resources\Tools\PreviewRecordTool;
use Noerd\Mcp\Resources\Tools\ResourceActionTool;
use Noerd\Mcp\Resources\Tools\ResourceLookupTool;
use Noerd\Mcp\Resources\Tools\UpdateRecordTool;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Resources\Field;
use Noerd\Resources\Operation;
use Noerd\Resources\Resource;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;
use Noerd\Resources\ResourceRegistry;
use Throwable;

/**
 * The generic MCP tools of every resource whose YAMLs open the channel, built on the ResourceGateway.
 */
final class ResourceTools
{
    public function __construct(private readonly ResourceRegistry $registry) {}

    /**
     * @return list<Tool>
     */
    public function open(): array
    {
        return $this->for(array_map(fn(Resource $resource): string => $resource->key(), $this->reachable()));
    }

    /**
     * The apps of the open resources the person may use.
     *
     * @return list<string>
     */
    public function reachableApps(): array
    {
        $apps = [];

        foreach ($this->reachable() as $resource) {
            foreach ([...$resource->accessRules(Operation::List), ...$resource->accessRules(Operation::Get)] as $rule) {
                $apps = [...$apps, ...($rule->apps ?? [])];
            }
        }

        return array_values(array_filter(array_unique($apps), fn(string $app): bool => AccessHelper::canUseApp($app)));
    }

    /**
     * On `agent` they act in the one tenant of the agent's run.
     *
     * @param  list<string>  $types
     * @return list<Tool>
     */
    public function for(array $types, string $channel = ResourceContext::MCP, ?int $tenantId = null): array
    {
        $tools = [];
        $tenantId ??= $this->defaultTenantId();

        foreach ($types as $type) {
            $resource = $this->registry->get($type);

            if (! $resource->opensChannel($channel)) {
                throw new InvalidArgumentException("The resource [{$type}] does not open the [{$channel}] channel (channels: of its list and detail YAML).");
            }
            $context = $this->contextFor($channel, $tenantId ?? 0);
            $offers = fn(Operation $operation): bool => $resource->offersOn($operation, $context);
            $fixed = $channel === ResourceContext::MCP ? null : $tenantId;
            $typeTools = [new DescribeResourceTool($type)];

            if ($offers(Operation::List)) {
                $typeTools[] = new ListRecordsTool($type);
            }
            if ($offers(Operation::Get)) {
                $typeTools[] = new GetRecordTool($type);
            }
            if ($offers(Operation::Create)) {
                $typeTools[] = new CreateRecordTool($type);
            }
            if ($offers(Operation::Update)) {
                $typeTools[] = new UpdateRecordTool($type);
            }
            if ($offers(Operation::Delete)) {
                $typeTools[] = new DeleteRecordTool($type);
            }

            array_push($typeTools, ...$this->aboutForm($resource, $channel, $tenantId));

            foreach ($this->screenActions($resource, $channel, $tenantId) as $action) {
                $typeTools[] = new ResourceActionTool($type, $action);
            }

            foreach ($this->screenLookups($resource, $channel, $tenantId) as $lookup) {
                $typeTools[] = new ResourceLookupTool($type, $lookup);
            }

            foreach ($typeTools as $tool) {
                $tools[] = $tool->onChannel($channel, $fixed);
            }
        }

        return $tools;
    }

    /**
     * What helps to fill the form in: its options and what follows from a field.
     *
     * @return list<Tool>
     */
    public function aboutForm(Resource $resource, string $channel = ResourceContext::MCP, ?int $tenantId = null): array
    {
        $context = $this->contextFor($channel, $tenantId ?? 0);

        if (! $resource->offersOn(Operation::Create, $context) && ! $resource->offersOn(Operation::Update, $context)) {
            return [];
        }

        return array_values(array_filter([
            $this->hasOptions($resource, $channel, $tenantId) ? new ListOptionsTool($resource->key()) : null,
            $resource->reactions() !== [] ? new PreviewRecordTool($resource->key()) : null,
        ]));
    }

    /**
     * While the tenant is open, the fields the resource declares itself decide.
     */
    private function hasOptions(Resource $resource, string $channel, ?int $tenantId): bool
    {
        if ($tenantId === null) {
            return array_any($resource->fields(), fn(Field $field): bool => ! $field->isReadOnly() && ($field->referenceType() !== null || $field->hasOptions()));
        }

        try {
            return app(ResourceGateway::class)->hasOptions($resource->key(), $this->contextFor($channel, $tenantId));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * An action no screen offers is no tool.
     *
     * @return list<string>
     */
    private function screenActions(Resource $resource, string $channel, ?int $tenantId): array
    {
        $all = array_values(array_map(
            fn(object $action): string => $action->name,
            array_filter($resource->actions(), fn(object $action): bool => $action->runsOn($channel)),
        ));

        if ($tenantId === null || $all === []) {
            return $all;
        }

        try {
            $offered = app(ResourceGateway::class)->actions($resource->key(), $this->contextFor($channel, $tenantId));
        } catch (Throwable) {
            return $all;
        }

        return array_values(array_map(fn(object $action): string => $action->name, $offered));
    }

    /**
     * @return list<string>
     */
    private function screenLookups(Resource $resource, string $channel, ?int $tenantId): array
    {
        $all = array_map(fn(object $lookup): string => $lookup->name, $resource->lookups());

        if ($tenantId === null || $all === []) {
            return $all;
        }

        try {
            $offered = app(ResourceGateway::class)->lookups($resource->key(), $this->contextFor($channel, $tenantId));
        } catch (Throwable) {
            return $all;
        }

        return array_values(array_map(fn(object $lookup): string => $lookup->name, $offered));
    }

    private function contextFor(string $channel, int $tenantId): ResourceContext
    {
        $user = NoerdAuth::user();

        return $channel === ResourceContext::AGENT && $user !== null
            ? ResourceContext::agent($tenantId, $user)
            : new ResourceContext($tenantId, $channel, user: $user);
    }

    private function defaultTenantId(): ?int
    {
        $user = NoerdAuth::user();

        return $user === null ? null : app(McpTenantsService::class)->current($user);
    }

    /**
     * @return list<resource>
     */
    private function reachable(): array
    {
        $user = NoerdAuth::user();
        $contexts = $user === null ? [] : $this->tenantsOf($user)
            ->map(fn(int $tenantId): ResourceContext => new ResourceContext($tenantId, ResourceContext::MCP, user: $user))
            ->all();
        $reachable = [];
        $usable = [];

        foreach ($this->registry->all() as $resource) {
            if (! $resource->opensChannel(ResourceContext::MCP)) {
                continue;
            }

            // One answer per pair of access rules: the resources of a module share it.
            $key = serialize([$resource->accessRules(Operation::List), $resource->accessRules(Operation::Get)]);
            $usable[$key] ??= $this->reachableInAny($resource, $contexts);

            if ($usable[$key]) {
                $reachable[] = $resource;
            }
        }

        return $reachable;
    }

    /**
     * While the person has yet to choose a tenant, every membership: a call then asks to switch first.
     *
     * @return Collection<int, int>
     */
    private function tenantsOf(NoerdUser $user): Collection
    {
        $mcpTenantsService = app(McpTenantsService::class);
        $current = $mcpTenantsService->current($user);

        return $current !== null
            ? collect([$current])
            : $mcpTenantsService->memberships($user)->map(fn(NoerdTenant $tenant): int => (int) $tenant->id);
    }

    /**
     * @param  list<ResourceContext>  $contexts
     */
    private function reachableInAny(Resource $resource, array $contexts): bool
    {
        foreach ($contexts as $context) {
            if ($resource->reachableBy($context)) {
                return true;
            }
        }

        return false;
    }
}
