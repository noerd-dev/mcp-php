<?php

declare(strict_types=1);

namespace Noerd\Mcp\Helpers;

final class McpFeature
{
    public const NAME = 'mcp';

    private const CONFIG_KEY = 'noerd-mcp.enabled';

    /**
     * A missing switch counts as on.
     */
    public static function enabled(): bool
    {
        return (bool) config(self::CONFIG_KEY, true);
    }
}
