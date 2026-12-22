<?php

declare(strict_types=1);

namespace Noerd\Mcp\Enums;

enum McpAccessLevel: string
{
    case None = 'none';
    case Read = 'read';
    case Write = 'write';
}
