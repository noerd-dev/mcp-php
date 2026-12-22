<?php

declare(strict_types=1);

namespace Noerd\Mcp\Contracts;

use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Models\NoerdUser;

/**
 * How far a person may use MCP in a tenant, on top of their permissions; a permissions module binds its own.
 */
interface McpAccess
{
    public function levelFor(NoerdUser $user, int $tenantId): McpAccessLevel;
}
