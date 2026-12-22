<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Noerd\Mcp\Contracts\McpAccess;
use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Models\NoerdUser;

/**
 * Without a permissions module everybody reads and writes what their permissions allow.
 */
final class FullMcpAccessService implements McpAccess
{
    public function levelFor(NoerdUser $user, int $tenantId): McpAccessLevel
    {
        return McpAccessLevel::Write;
    }
}
