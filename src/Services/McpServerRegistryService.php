<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use InvalidArgumentException;
use Laravel\Mcp\Server;
use Noerd\Mcp\Data\McpServerDefinition;

/**
 * The hand-written tools the modules contribute to the MCP endpoint.
 */
final class McpServerRegistryService
{
    /** @var array<string, McpServerDefinition> */
    private array $servers = [];

    /**
     * @param  class-string<Server>  $serverClass
     * @param  string|list<string>  $apps
     */
    public function register(string $key, string $serverClass, string|array $apps, string $label, ?string $description = null): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]*$/', $key) !== 1) {
            throw new InvalidArgumentException("The MCP server key [{$key}] must be kebab-case.");
        }

        $this->servers[$key] = new McpServerDefinition(
            key: $key,
            serverClass: $serverClass,
            apps: array_values((array) $apps),
            label: $label,
            description: $description,
        );
    }

    /**
     * @return array<string, McpServerDefinition>
     */
    public function all(): array
    {
        return $this->servers;
    }
}
