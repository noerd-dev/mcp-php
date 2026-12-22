<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Mcp\Tools\Dialogs\DialogTools;
use Noerd\Mcp\Tools\Dialogs\StandaloneDialogTool;
use Noerd\Resources\Definition\ResourceDirectory;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * @param  list<string>  $channels
 * @param  array<string, mixed>  $field
 */
function zzStampYaml(array $channels = ['screen', 'mcp'], array $field = ['type' => 'text', 'required' => true, 'max' => 50]): void
{
    writeScreenYaml('zzmcp::stamp-zz-note-dialog', ['apps' => ['ZZMCP'], 'channels' => $channels, 'fields' => [['field' => 'note', ...$field]]], 'dialog');
    StaticConfigHelper::flushRuntimeCaches();
}

beforeEach(function (): void {
    $this->user = createNoerdUserForApp(self::ZZ_APP);

    zzStampYaml();
    app(ResourceDirectory::class)->addNamespace('Noerd\\Mcp\\Tests\\Fixtures\\DialogDesk\\Resources');
});

afterEach(function (): void {
    File::deleteDirectory(appConfigsPath('zzmcp'));
    StaticConfigHelper::flushRuntimeCaches();
    app(ResourceDirectory::class)->forget();
});

it('runs a dialog without a resource through the endpoint with its validation', function (): void {
    $this->zzActAsMcpUser($this->user->id);

    expect($this->zzCallTool('execute_tools', ['calls' => [['name' => 'stamp_zz_note', 'arguments' => ['note' => 'via mcp']]]])->assertOk()->streamedContent())->toContain('VIA MCP')
        ->and($this->zzCallTool('execute_tools', ['calls' => [['name' => 'stamp_zz_note', 'arguments' => ['note' => str_repeat('x', 51)]]]])->streamedContent())->toContain('50');
});

it('logs no value of a password field, whatever the field is called', function (): void {
    zzStampYaml(field: ['type' => 'password']);
    $this->zzActAsMcpUser($this->user->id);

    $this->zzCallTool('execute_tools', ['calls' => [['name' => 'stamp_zz_note', 'arguments' => ['note' => 'hidden']]]])->assertOk();

    expect(json_encode(McpRequest::query()->acrossTenants()->sole()->arguments))->toContain('[redacted]')->not->toContain('hidden');
});

it('lists the dialog in the channel catalog under its own block while its YAML opens MCP', function (): void {
    foreach ([[], ['--user' => (string) $this->user->id]] as $options) {
        $groups = array_filter($this->zzMcpCalls($options), fn(array $calls): bool => in_array('stamp_zz_note', $calls, true));

        expect($groups)->toBe(['dialog:stamp_zz_note' => ['stamp_zz_note' => 'stamp_zz_note']]);
    }

    zzStampYaml(['screen']);

    expect($this->zzMcpCalls())->not->toHaveKey('dialog:stamp_zz_note');
});

it('tells a client to ask first and marks the dialog as destructive', function (): void {
    $tool = new StandaloneDialogTool('stamp_zz_note');

    expect($tool->description())->toStartWith('Stamps a note in capitals. Ask the user first: ')
        ->and($tool->annotations()['destructiveHint'])->toBeTrue();
});

it('offers the dialog only to a person of its app', function (): void {
    $this->actingAs($this->user, NoerdAuth::GUARD);
    $tool = new StandaloneDialogTool('stamp_zz_note');

    expect(array_map(fn(Tool $tool): string => $tool->name(), app(DialogTools::class)->open()))->toBe(['stamp_zz_note'])
        ->and((string) $tool->handle(new Request(['note' => 'a']))->content())->toContain('"stamped"');

    $this->actingAs(createNoerdUserForApp('ZZOTHER'), NoerdAuth::GUARD);

    expect(app(DialogTools::class)->open())->toBe([])
        ->and($tool->handle(new Request(['note' => 'a']))->isError())->toBeTrue();
});

it('counts the dialog against the limit of the channel', function (): void {
    $this->actingAs($this->user, NoerdAuth::GUARD);
    config(['noerd.resources.channels.mcp.rate_limit' => 1]);
    $tool = new StandaloneDialogTool('stamp_zz_note');

    expect($tool->handle(new Request(['note' => 'a']))->isError())->toBeFalse();

    $refused = $tool->handle(new Request(['note' => 'a']));

    expect($refused->isError())->toBeTrue()
        ->and((string) $refused->content())->toContain('Too many requests.');
});

it('names the fields of the dialog as its input', function (): void {
    $this->actingAs($this->user, NoerdAuth::GUARD);

    expect((new StandaloneDialogTool('stamp_zz_note'))->toArray()['inputSchema'])
        ->properties->note->type->toBe('string')
        ->required->toBe(['note']);
});

it('describes nothing for a dialog the installation does not have', function (): void {
    $tool = new StandaloneDialogTool('zz_unknown_dialog');

    expect($tool->description())->toBe('')
        ->and($tool->annotations()['destructiveHint'])->toBeFalse();
});
