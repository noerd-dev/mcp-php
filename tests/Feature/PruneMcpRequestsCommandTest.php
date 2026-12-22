<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Noerd\Mcp\Enums\McpRequestStatus;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Noerd\Services\TenantContextService;

uses(TestCase::class, RefreshDatabase::class);

function zzLoggedRequest(?int $tenantId, int $daysAgo): void
{
    $write = fn() => (new McpRequest(['tenant_id' => $tenantId, 'method' => 'tools/list', 'status' => McpRequestStatus::Ok, 'http_status' => 200, 'duration_ms' => 1, 'created_at' => now()->subDays($daysAgo)]))->saveQuietly();

    $tenantId === null ? TenantContextService::system($write) : TenantContextService::run($tenantId, $write);
}

it('deletes the entries of every tenant older than the retention', function (): void {
    $first = NoerdTenant::factory()->create()->id;
    $second = NoerdTenant::factory()->create()->id;
    zzLoggedRequest($first, 100);
    zzLoggedRequest($second, 100);
    zzLoggedRequest(null, 100);
    zzLoggedRequest($first, 10);

    config(['noerd-mcp.log.retention_days' => 90]);

    $this->artisan('noerd-mcp:prune-requests')->expectsOutputToContain('Deleted 3')->assertSuccessful();

    expect(McpRequest::query()->acrossTenants()->count())->toBe(1);
});

it('takes the retention from the option', function (): void {
    zzLoggedRequest(NoerdTenant::factory()->create()->id, 10);

    $this->artisan('noerd-mcp:prune-requests', ['--days' => 5])->assertSuccessful();

    expect(McpRequest::query()->acrossTenants()->count())->toBe(0);
});

it('deletes nothing for a retention that is no positive number of days', function (string $days): void {
    zzLoggedRequest(NoerdTenant::factory()->create()->id, 100);

    $this->artisan('noerd-mcp:prune-requests', ['--days' => $days])->assertFailed();

    expect(McpRequest::query()->acrossTenants()->count())->toBe(1);
})->with(['abc', '-5', '0']);
