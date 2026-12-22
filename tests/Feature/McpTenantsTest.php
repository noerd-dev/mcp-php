<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Resources\Tools\CreateRecordTool;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNote;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Symfony\Component\HttpFoundation\StreamedResponse;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * What a tool answered and whether it is an error.
 *
 * @return array{0: array<string, mixed>|string, 1: bool}
 */
function zzToolAnswer(TestResponse $response): array
{
    $response->assertOk();

    // execute_tools answers as an event stream: its last `data:` line.
    if ($response->baseResponse instanceof StreamedResponse) {
        preg_match_all('/^data: (.+)$/m', $response->streamedContent(), $events);
        $message = json_decode((string) end($events[1]), true);
    } else {
        $message = $response->json();
    }

    $content = $message['result']['content'] ?? [];
    $text = implode("\n", array_map(fn(array $part): string => (string) ($part['text'] ?? ''), $content));
    $decoded = json_decode($text, true);

    return [is_array($decoded) ? $decoded : $text, (bool) ($message['result']['isError'] ?? false)];
}

beforeEach(function (): void {
    $this->zzRegisterServer();
    $this->user = createNoerdUserForApp(self::ZZ_APP);
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->zzScreens('mcp-note', ['title' => 'text']);
    $this->user->setting->update(['selected_tenant_id' => $this->tenantId, 'locale' => 'en']);

    $this->second = NoerdTenant::factory()->create(['name' => 'Zz Second']);
    $this->second->addMember($this->user, 'ADMIN');
    $this->foreign = NoerdTenant::factory()->create(['name' => 'Zz Foreign']);

    $this->zzNotes();
});

it('lists the companies the person is a member of, the current one marked', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    [$answer, $isError] = zzToolAnswer($this->zzCallTool('list_tenants'));

    expect($isError)->toBeFalse()
        ->and(collect($answer['tenants'])->pluck('current', 'id')->all())->toEqual([
            $this->tenantId => true,
            $this->second->id => false,
        ]);
});

it('offers no record tool a company argument', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    [$answer] = zzToolAnswer($this->zzCallTool('search_tools', ['query' => 'create_zz_mcp_note']));

    expect(json_encode($answer))->toContain('create_zz_mcp_note')->not->toContain('tenant_id');
});

it('writes in the company the person works in and names it in the answer', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    $create = fn(array $arguments): array => zzToolAnswer($this->zzCallTool('execute_tools', ['calls' => [
        ['name' => 'create_zz_mcp_note', 'arguments' => $arguments],
    ]]));

    [, $isRefused] = $create(['title' => 'There', 'tenant_id' => $this->second->id]);
    [$answer, $isError] = $create(['title' => 'Here']);

    expect($isRefused)->toBeTrue()
        ->and($isError)->toBeFalse()
        ->and(json_encode($answer))->toContain((string) $this->tenantId)
        ->and(ZzMcpNote::query()->acrossTenants()->sole()->tenant_id)->toBe($this->tenantId);
});

it('switches to another company of the person, and the application follows', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    [$switched, $refused] = zzToolAnswer($this->zzCallTool('switch_tenant', ['tenant_id' => $this->second->id]));
    [, $isError] = zzToolAnswer($this->zzCallTool('execute_tools', ['calls' => [
        ['name' => 'create_zz_mcp_note', 'arguments' => ['title' => 'After the switch']],
    ]]));

    expect($refused)->toBeFalse()
        ->and($switched['company']['id'])->toBe($this->second->id)
        ->and($isError)->toBeFalse()
        ->and(ZzMcpNote::query()->acrossTenants()->sole()->tenant_id)->toBe($this->second->id)
        ->and((int) $this->user->userSetting()->value('selected_tenant_id'))->toBe($this->second->id);
});

it('refuses to switch to a company the person is not a member of, a super admin as well', function (): void {
    $this->user->forceFill(['super_admin' => true])->save();
    $this->zzActAsMcpUser($this->user->id);

    [$list] = zzToolAnswer($this->zzCallTool('list_tenants'));
    [$answer, $isError] = zzToolAnswer($this->zzCallTool('switch_tenant', ['tenant_id' => $this->foreign->id]));

    expect(collect($list['tenants'])->pluck('id')->all())->not->toContain($this->foreign->id)
        ->and($isError)->toBeTrue()
        ->and(json_encode($answer))->toContain('list_tenants')
        ->and((int) $this->user->userSetting()->value('selected_tenant_id'))->toBe($this->tenantId);
});

it('reads only the records of the company the person works in', function (): void {
    inTenant($this->tenantId, fn(): ZzMcpNote => ZzMcpNote::create(['title' => 'Of the current']));
    inTenant($this->second->id, fn(): ZzMcpNote => ZzMcpNote::create(['title' => 'Of the second']));
    $this->zzActAsMcpUser($this->user->id);

    [$answer] = zzToolAnswer($this->zzCallTool('execute_tools', ['calls' => [
        ['name' => 'list_zz_mcp_notes', 'arguments' => []],
    ]]));

    expect(json_encode($answer))->toContain('Of the current')->not->toContain('Of the second');
});

it('offers a resource bound to apps only in a company that has the app', function (): void {
    $this->zzScreenAccess('mcp-note', ['apps' => [self::ZZ_APP]]);
    $this->actingAs($this->user, 'noerd');

    $catalog = fn(): array => array_map(fn(Tool $tool): string => $tool->name(), app(McpToolsService::class)->forUser()->catalog);
    expect($catalog())->toContain('create_zz_mcp_note');

    TenantHelper::setSelectedTenantId($this->second->id);
    expect($catalog())->not->toContain('create_zz_mcp_note');
});

it('files a request under the company its calls ran in', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    $this->zzCallTool('execute_tools', ['calls' => [
        ['name' => 'create_zz_mcp_note', 'arguments' => ['title' => 'First']],
    ]]);
    $this->zzCallTool('switch_tenant', ['tenant_id' => $this->second->id]);
    $this->zzCallTool('execute_tools', ['calls' => [
        ['name' => 'create_zz_mcp_note', 'arguments' => ['title' => 'Second']],
    ]]);

    expect(McpRequest::query()->acrossTenants()->orderBy('id')->pluck('tenant_id')->all())->toEqual([$this->tenantId, $this->tenantId, $this->second->id]);
});

it('offers no company tools while tenants are switched off and one company exists', function (): void {
    config(['noerd.tenants.enabled' => false]);
    $this->second->delete();
    $this->foreign->delete();
    $this->actingAs($this->user, 'noerd');

    $toolset = app(McpToolsService::class)->forUser();
    $names = array_map(fn(Tool $tool): string => $tool->name(), $toolset->tools);

    expect($names)->not->toContain('list_tenants')->not->toContain('switch_tenant');
});

it('asks a super admin for the company while they work in one they are no member of', function (): void {
    $this->user->forceFill(['super_admin' => true])->save();
    $this->user->userSetting()->update(['selected_tenant_id' => $this->foreign->id]);
    $this->actingAs($this->user, 'noerd');

    $answer = (new CreateRecordTool('zz_mcp_note'))->handle(new Request(['title' => 'Nowhere']));

    expect($answer->isError())->toBeTrue()
        ->and((string) $answer->content())->toContain('switch_tenant')
        ->and(ZzMcpNote::query()->acrossTenants()->count())->toBe(0);
});
