<?php

declare(strict_types=1);

namespace Noerd\Mcp\Data;

use Laravel\Mcp\Server\Tool;

final readonly class McpToolset
{
    /**
     * @param  list<Tool>  $tools
     * @param  list<Tool>  $catalog
     * @param  array<string, string>  $instructions
     */
    public function __construct(
        public array $tools = [],
        public array $catalog = [],
        public array $instructions = [],
    ) {}
}
