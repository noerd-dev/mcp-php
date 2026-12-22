<?php

declare(strict_types=1);

namespace Noerd\Mcp\Data;

use Laravel\Mcp\Server;

/**
 * The tools a module contributes; its server class only holds them and is never served on its own.
 */
final readonly class McpServerDefinition
{
    /**
     * @param  class-string<Server>  $serverClass
     * @param  list<string>  $apps
     */
    public function __construct(
        public string $key,
        public string $serverClass,
        public array $apps,
        public string $label,
        public ?string $description = null,
    ) {}
}
