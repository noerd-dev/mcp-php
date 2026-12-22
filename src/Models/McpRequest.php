<?php

declare(strict_types=1);

namespace Noerd\Mcp\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Noerd\Mcp\Enums\McpRequestStatus;
use Noerd\Mcp\Services\McpRequestLoggerService;
use Noerd\Models\NoerdUser;
use Noerd\Traits\NoerdModel;

/**
 * One MCP request of an authenticated person, written only by {@see McpRequestLoggerService}.
 */
class McpRequest extends Model
{
    use NoerdModel;

    public const UPDATED_AT = null;

    protected $table = 'mcp_requests';

    protected $guarded = [];

    protected $casts = [
        'arguments' => 'array',
        'status' => McpRequestStatus::class,
        'duration_ms' => 'int',
        'http_status' => 'int',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(NoerdUser::class, 'user_id');
    }
}
