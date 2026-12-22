<?php

declare(strict_types=1);

namespace Noerd\Mcp\Commands;

use Illuminate\Console\Command;
use Noerd\Mcp\Models\McpRequest;

class PruneMcpRequestsCommand extends Command
{
    protected $signature = 'noerd-mcp:prune-requests {--days= : Retention in days (default config noerd-mcp.log.retention_days)}';

    protected $description = 'Delete MCP access log entries older than the retention';

    public function handle(): int
    {
        $days = filter_var($this->option('days') ?? config('noerd-mcp.log.retention_days', 90), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($days === false) {
            $this->error('The retention is a whole number of days, at least 1. Nothing was deleted.');

            return self::FAILURE;
        }

        $deleted = McpRequest::query()
            ->acrossTenants()
            ->where('created_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} MCP access log entries older than {$days} days.");

        return self::SUCCESS;
    }
}
