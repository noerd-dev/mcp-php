<?php

declare(strict_types=1);

namespace Noerd\Mcp\Lint;

use Laravel\Mcp\Server\Tools\ToolSearch;
use Noerd\Contracts\Linter;
use Noerd\Data\ChannelCall;
use Noerd\Lint\ConfigLinter;
use Noerd\Mcp\Data\McpServerDefinition;
use Noerd\Mcp\Services\McpServerRegistryService;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Resources\Operation;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRegistry;
use Noerd\Services\ChannelCatalogService;
use ReflectionClass;
use Throwable;

/**
 * Two MCP tools of one name: the endpoint keeps the first and leaves the other out.
 *
 * @internal
 */
final class DuplicateToolNamesLinter implements Linter
{
    private const array RESOURCE_KINDS = ['action', 'dialog', 'lookup', 'describe', 'options', 'preview'];

    public function __construct(
        private readonly ChannelCatalogService $channelCatalogService,
        private readonly ResourceRegistry $resourceRegistry,
        private readonly McpServerRegistryService $mcpServerRegistryService,
        private readonly McpToolsService $mcpToolsService,
    ) {}

    public function lint(): array
    {
        try {
            $calls = $this->channelCatalogService->calls(channels: [ResourceContext::MCP]);
        } catch (Throwable $exception) {
            return [['file' => '', 'location' => 'mcp', 'severity' => ConfigLinter::WARNING, 'message' => 'The MCP tool names were not checked: ' . $exception->getMessage()]];
        }

        $origins = array_fill_keys(McpToolsService::RESERVED_NAMES, [ToolSearch::class => '']);
        $servers = array_map(fn(McpServerDefinition $definition): string => $definition->serverClass, $this->mcpServerRegistryService->all());

        foreach ($calls as $call) {
            $origin = $this->origin($call);

            if ($origin !== null && ! in_array($origin, $servers, true)) {
                $origins[$call->call][$origin] = $this->file($call);
            }
        }

        // The catalog names a module tool after the last server offering it, so the servers are asked themselves.
        foreach ($this->mcpServerRegistryService->all() as $definition) {
            foreach ($this->mcpToolsService->serverTools($definition) as $tool) {
                $origins[$tool->name()][$definition->serverClass] = (string) (new ReflectionClass($definition->serverClass))->getFileName();
            }
        }

        $issues = [];

        foreach ($origins as $name => $files) {
            if (count($files) < 2) {
                continue;
            }

            $issues[] = [
                'file' => (string) array_values($files)[1],
                'location' => $name,
                'severity' => ConfigLinter::ERROR,
                'message' => "MCP offers two tools named [{$name}] (" . implode(', ', array_keys($files)) . '): the endpoint leaves all but the first out.',
            ];
        }

        return $issues;
    }

    /**
     * Who defines the tool of a call; null for a call another module lists for a tool it does not define (the history of a record).
     */
    private function origin(ChannelCall $call): ?string
    {
        return match (true) {
            $call->settings !== null => 'settings',
            $call->resource !== null => Operation::tryFrom($call->kind) !== null || in_array($call->kind, self::RESOURCE_KINDS, true) ? 'resource ' . $call->resource : null,
            default => $call->owner ?? $call->call,
        };
    }

    private function file(ChannelCall $call): string
    {
        $class = $call->resource !== null && $call->settings === null
            ? $this->resourceRegistry->get($call->resource)::class
            : $call->owner;

        return $class !== null && class_exists($class) ? (string) (new ReflectionClass($class))->getFileName() : '';
    }
}
