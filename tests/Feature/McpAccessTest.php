<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Tool;
use Noerd\Mcp\Contracts\McpAccess;
use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

function zzMcpAccess(McpAccessLevel $level): void
{
    app()->instance(McpAccess::class, new class ($level) implements McpAccess {
        public function __construct(private readonly McpAccessLevel $level) {}

        public function levelFor(NoerdUser $user, int $tenantId): McpAccessLevel
        {
            return $this->level;
        }
    });
}

/**
 * @return list<string>
 */
function zzOfferedTools(): array
{
    $toolset = app(McpToolsService::class)->forUser();

    return array_map(fn(Tool $tool): string => $tool->name(), [...$toolset->tools, ...$toolset->catalog]);
}

beforeEach(function (): void {
    config(['noerd.tenants.enabled' => true]);
    $this->zzRegisterServer();
    $this->user = createNoerdUserForApp(self::ZZ_APP);
    $this->actingAs($this->user, 'noerd');
});

it('offers a person who may only read the read-only tools and the company switch', function (): void {
    zzMcpAccess(McpAccessLevel::Read);
    $toolset = app(McpToolsService::class)->forUser();
    $writing = array_filter([...$toolset->tools, ...$toolset->catalog], fn(Tool $tool): bool => ! ($tool->annotations()['readOnlyHint'] ?? false));

    expect(array_map(fn(Tool $tool): string => $tool->name(), array_values($writing)))->toBe(['switch_tenant'])
        ->and(zzOfferedTools())->toContain('list_tenants')->not->toContain('zz_echo')->not->toContain('zz_fail');
});

it('offers a person without MCP access no tool but the company switch', function (): void {
    zzMcpAccess(McpAccessLevel::None);

    expect(zzOfferedTools())->toBe(['list_tenants', 'switch_tenant'])
        ->and(app(McpToolsService::class)->forUser()->instructions)->toBe([]);
});
