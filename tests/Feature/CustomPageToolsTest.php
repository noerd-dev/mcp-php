<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\Fixtures\ZzUuidNote;
use Noerd\Mcp\Tests\Fixtures\ZzUuidNoteResource;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Mcp\Tools\CustomPages\CustomPageMethodTool;
use Noerd\Mcp\Tools\CustomPages\CustomPageTools;
use Noerd\Resources\Definition\ResourceDirectory;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRegistry;
use Noerd\Services\CustomPageDirectoryService;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * @param  list<string>  $channels
 */
function zzDeskYaml(array $channels): void
{
    $path = appConfigsPath('zzmcp/custom/zz-desk.yml');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, Yaml::dump(['apps' => ['ZZMCP'], 'channels' => $channels]));
    StaticConfigHelper::flushRuntimeCaches();
}

beforeEach(function (): void {
    $this->user = createNoerdUserForApp(self::ZZ_APP);

    zzDeskYaml(['screen', 'mcp']);
    app(ResourceDirectory::class)->addNamespace('Noerd\\Mcp\\Tests\\Fixtures\\CustomDesk\\Resources');
    app(CustomPageDirectoryService::class)->forget();
});

afterEach(function (): void {
    File::deleteDirectory(appConfigsPath('zzmcp'));
    StaticConfigHelper::flushRuntimeCaches();
    app(CustomPageDirectoryService::class)->forget();
});

it('lists the tools of a custom page under its own block, not as module tools', function (array $options): void {
    $calls = $this->zzMcpCalls($options);
    $moduleCalls = array_merge(...array_values(array_filter($calls, fn(string $group): bool => str_starts_with($group, 'tools:'), ARRAY_FILTER_USE_KEY)));

    expect($calls['custom:zz_desk'])->toBe(['copy' => 'zz_desk_copy', 'echo' => 'zz_desk_echo', 'stamp' => 'zz_desk_stamp'])
        ->and($moduleCalls)->toContain('list_tenants')->not->toContain('zz_desk_stamp')->not->toContain('zz_desk_echo');
})->with([
    'without a person' => [[]],
    'for a person' => fn(): array => ['--user' => (string) $this->user->id],
]);

it('runs the tools of a custom page through the endpoint with their validation', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    expect($this->zzCallTool('execute_tools', ['calls' => [['name' => 'zz_desk_echo', 'arguments' => ['word' => 'Hallo']]]])->assertOk()->streamedContent())->toContain('Hallo')
        ->and($this->zzCallTool('execute_tools', ['calls' => [['name' => 'zz_desk_stamp', 'arguments' => ['note' => 'via mcp']]]])->assertOk()->streamedContent())->toContain('VIA MCP')
        ->and($this->zzCallTool('execute_tools', ['calls' => [['name' => 'zz_desk_stamp', 'arguments' => ['note' => str_repeat('x', 51)]]]])->streamedContent())->toContain('50')
        ->and($this->zzCallTool('execute_tools', ['calls' => [['name' => 'zz_desk_stamp', 'arguments' => ['note' => 'x', 'remark' => 'y']]]])->streamedContent())->toContain('Unknown name: remark. Allowed: note.');
});

it('closes a custom page to MCP when its YAML does not name the channel', function (): void {
    zzDeskYaml(['screen']);

    expect($this->zzMcpCalls())->not->toHaveKey('custom:zz_desk');
});

it('names a file as base64 content in the input of a tool', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    $found = $this->zzCallTool('search_tools', ['query' => 'zz_desk_copy'])->assertOk()->getContent();

    expect($found)->toContain('content_base64');
});

it('takes a file as base64 and answers one as a link with its text', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    $answer = $this->zzCallTool('execute_tools', ['calls' => [['name' => 'zz_desk_copy', 'arguments' => ['file' => ['name' => 'note.txt', 'content_base64' => base64_encode('from mcp')]]]]])
        ->assertOk()
        ->streamedContent();

    expect($answer)->toContain('FROM MCP', 'copy.txt', 'signature=');
});

it('marks what a tool of a page does: reading, writing, worth asking first', function (): void {
    $this->actingAs($this->user, NoerdAuth::GUARD);
    $tools = collect(app(CustomPageTools::class)->open())->keyBy(fn(Tool $tool): string => $tool->name());

    expect($tools->keys()->sort()->values()->all())->toBe(['zz_desk_copy', 'zz_desk_echo', 'zz_desk_stamp'])
        ->and($tools['zz_desk_echo']->annotations()['readOnlyHint'])->toBeTrue()
        ->and($tools['zz_desk_stamp']->annotations()['destructiveHint'])->toBeTrue()
        ->and($tools['zz_desk_stamp']->description())->toEndWith('Ask the user first.')
        ->and($tools['zz_desk_copy']->annotations()['destructiveHint'])->toBeFalse()
        ->and($tools['zz_desk_copy']->description())->toBe('Copies a text file.');
});

it('refuses the tools of a page to a person without its app and beyond the limit of the channel', function (): void {
    $this->actingAs($this->user, NoerdAuth::GUARD);
    config(['noerd.resources.channels.mcp.rate_limit' => 1]);
    $tool = new CustomPageMethodTool('zz_desk', 'echo');

    expect($tool->handle(new Request(['word' => 'a']))->isError())->toBeFalse()
        ->and((string) $tool->handle(new Request(['word' => 'a']))->content())->toContain('Too many requests.');

    $this->actingAs(createNoerdUserForApp('ZZOTHER'), NoerdAuth::GUARD);

    expect($tool->handle(new Request(['word' => 'a']))->isError())->toBeTrue();
});

it('runs a tool of a page whose record is named by a uuid', function (): void {
    Schema::create('zz_uuid_notes', function (Blueprint $table): void {
        $table->temporary();
        $table->uuid('id')->primary();
        $table->foreignId('tenant_id');
        $table->string('title');
        $table->timestamps();
    });
    $this->zzScreens('uuid-note', ['title' => 'text']);
    zzDeskYaml(['screen', 'mcp']);
    app(ResourceRegistry::class)->register(ZzUuidNoteResource::class, 'zz_uuid_note', [
        'plural' => 'zz_uuid_notes',
        'label' => 'note',
        'channels' => [ResourceContext::MCP],
        'fields' => ['title' => ['type' => 'string']],
    ]);
    app(ResourceDirectory::class)->addNamespace('Noerd\\Mcp\\Tests\\Fixtures\\UuidDesk\\Resources');
    $this->actingAs($this->user, NoerdAuth::GUARD);
    $note = inTenant((int) $this->user->selected_tenant_id, fn(): ZzUuidNote => ZzUuidNote::create(['title' => 'Zz found']));
    $tool = new CustomPageMethodTool('zz_uuid_desk', 'title');

    expect($tool->toArray()['inputSchema']['properties']['id']['type'])->toBe('string')
        ->and((string) $tool->handle(new Request(['id' => $note->id]))->content())->toContain('Zz found')
        ->and($tool->handle(new Request(['id' => 'nowhere']))->isError())->toBeTrue();
});
