<?php

declare(strict_types=1);

namespace Noerd\Mcp\Enums;

enum McpRequestStatus: string
{
    case Ok = 'ok';
    case Error = 'error';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Ok => __('OK'),
            self::Error => __('Error'),
            self::Refused => __('Refused'),
        };
    }
}
