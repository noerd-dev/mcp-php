<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Tool;
use Noerd\Mcp\Resources\ResourceTools;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Noerd\Services\RequestStateService;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * The tools of the module servers, without those of resources and settings.
 *
 * @param  array<string, mixed>  $options
 * @return list<string>
 */
function zzModuleCalls(array $options = []): array
{
    return collect(test()->zzMcpCalls($options))
        ->filter(fn(array $calls, string $group): bool => str_starts_with($group, 'tools:'))
        ->flatMap(fn(array $calls): array => array_values($calls))
        ->values()
        ->all();
}

beforeEach(function (): void {
    $this->zzRegisterServer();
    $this->user = createNoerdUserForApp(self::ZZ_APP);
});

it('lists the tools of every module server without a person', function (): void {
    expect(zzModuleCalls())->toContain('list_tenants', 'zz_echo', 'zz_fail');
});

it('names the company switch only while the screens show tenants', function (): void {
    config(['noerd.tenants.enabled' => false]);
    RequestStateService::forget('noerd.tenancy');

    expect(zzModuleCalls())->toContain('zz_echo')->not->toContain('list_tenants')->not->toContain('switch_tenant');
});

it('lists the module tools of a person only where they may use the app', function (): void {
    $other = NoerdTenant::factory()->create();
    $other->addMember($this->user, 'USER');

    expect(zzModuleCalls(['--user' => (string) $this->user->id, '--tenant' => (string) $this->user->selected_tenant_id]))->toContain('zz_echo', 'zz_fail')
        ->and(zzModuleCalls(['--user' => (string) $this->user->id, '--tenant' => (string) $other->id]))->not->toContain('zz_echo');
});

it('narrows the tools of a module server to its app', function (): void {
    expect(zzModuleCalls(['--app' => self::ZZ_APP]))->toBe(['zz_echo', 'zz_fail']);
});

it('names the tools of a resource as the endpoint does', function (): void {
    $this->zzScreens('mcp-note', ['title' => 'text']);
    $this->zzRegisterNotes();

    $calls = $this->zzMcpCalls(['--resource' => 'zz_mcp_note']);
    $served = array_map(fn(Tool $tool): string => $tool->name(), app(ResourceTools::class)->for(['zz_mcp_note']));

    expect($calls)->toHaveCount(1)
        ->and(array_values(reset($calls)))->toEqualCanonicalizing($served)->toContain('describe_zz_mcp_notes', 'list_zz_mcp_notes', 'update_zz_mcp_note');
});
