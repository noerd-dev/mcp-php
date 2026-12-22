<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Tool;
use Noerd\Mcp\Resources\ResourceTools;
use Noerd\Mcp\Resources\Tools\CreateRecordTool;
use Noerd\Mcp\Resources\Tools\DeleteRecordTool;
use Noerd\Mcp\Resources\Tools\DescribeResourceTool;
use Noerd\Mcp\Resources\Tools\GetRecordTool;
use Noerd\Mcp\Resources\Tools\ListOptionsTool;
use Noerd\Mcp\Resources\Tools\ListRecordsTool;
use Noerd\Mcp\Resources\Tools\PreviewRecordTool;
use Noerd\Mcp\Resources\Tools\ResourceActionTool;
use Noerd\Mcp\Resources\Tools\ResourceLookupTool;
use Noerd\Mcp\Resources\Tools\UpdateRecordTool;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNote;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNoteResource;
use Noerd\Mcp\Tests\Fixtures\ZzRecordServer;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Noerd\Resources\Definition\ResourceDirectory;
use Noerd\Resources\ResourceContext;
use Noerd\Services\PicklistRegistryService;
use Symfony\Component\Yaml\Exception\ParseException;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * @return Collection<string, Tool>
 */
function zzNoteTools(string $channel = ResourceContext::MCP, ?int $tenantId = null): Collection
{
    return collect(app(ResourceTools::class)->for(['zz_mcp_note'], $channel, $tenantId))->keyBy(fn(Tool $tool): string => $tool->name());
}

function zzOfferNoteSteps(): void
{
    writeScreenYaml('zzmcp::close-zz-mcp-note-dialog', ['fields' => [['field' => 'reason', 'type' => 'text', 'required' => true, 'max' => 50]]], 'dialog');
    writeScreenYaml('zzmcp::zz-mcp-note-detail', [
        'fields' => [['field' => 'title', 'type' => 'text']],
        'actions' => [
            ['label' => 'Count', 'action' => 'count_zz_mcp_notes'],
            ['label' => 'Touch', 'action' => 'touch_zz_mcp_note'],
            ['label' => 'Close', 'dialog' => 'close_zz_mcp_note'],
        ],
        'lookups' => ['count_zz_mcp_letters'],
    ], 'detail');

    app(ResourceDirectory::class)->addNamespace('Noerd\\Mcp\\Tests\\Fixtures\\NoteSteps\\Resources');
    test()->zzRegisterNotes();
}

beforeEach(function (): void {
    $this->tenantId = actingAsNoerdUserForApp('ZZMCPREC')->selected_tenant_id;
    $this->zzScreens('mcp-note', ['title' => 'text', 'created_at' => 'datetime']);
    $this->zzNotes();
});

afterEach(function (): void {
    ZzMcpNoteResource::$reactions = [];
});

it('offers one tool per operation, the reading ones read-only', function (): void {
    $tools = zzNoteTools();

    expect($tools->keys()->all())->toBe(['describe_zz_mcp_notes', 'list_zz_mcp_notes', 'get_zz_mcp_note', 'create_zz_mcp_note', 'update_zz_mcp_note', 'delete_zz_mcp_note'])
        ->and($tools->filter(fn(Tool $tool): bool => $tool->annotations()['readOnlyHint'] ?? false)->keys()->all())->toBe(['describe_zz_mcp_notes', 'list_zz_mcp_notes', 'get_zz_mcp_note']);
});

it('offers the options and the preview of a form that has them, both read-only', function (): void {
    app(PicklistRegistryService::class)->register('zzMcpTitles', fn(): array => ['a' => 'Alpha', 'b' => 'Beta']);
    $this->zzRegisterNotes(['title' => ['options' => 'zzMcpTitles']]);
    ZzMcpNoteResource::$reactions = ['title' => fn(array $values): array => $values];

    $tools = zzNoteTools();

    expect($tools->keys())->toContain('list_zz_mcp_note_options', 'preview_zz_mcp_note')
        ->and($tools['list_zz_mcp_note_options']->annotations()['readOnlyHint'])->toBeTrue()
        ->and($tools['preview_zz_mcp_note']->annotations()['readOnlyHint'])->toBeTrue();
});

it('lists the options of a field, searched, and refuses a field it does not offer', function (): void {
    app(PicklistRegistryService::class)->register('zzMcpTitles', fn(?string $search = null): array => array_filter(['a' => 'Alpha', 'b' => 'Beta'], fn(string $label): bool => $search === null || str_contains($label, $search)));
    $this->zzRegisterNotes(['title' => ['options' => 'zzMcpTitles']]);
    $tool = new ListOptionsTool('zz_mcp_note');

    ZzRecordServer::tool($tool, ['field' => 'title'])->assertOk()->assertSee(['Alpha', 'Beta']);
    ZzRecordServer::tool($tool, ['field' => 'title', 'search' => 'Be'])->assertOk()->assertSee('Beta')->assertDontSee('Alpha');
    ZzRecordServer::tool($tool, ['field' => 'tenant_id'])->assertHasErrors();

    expect($tool->toArray()['inputSchema']['required'])->toBe(['field']);
});

it('previews what the form fills in after a field was set, and stores nothing', function (): void {
    ZzMcpNoteResource::$reactions = ['title' => fn(array $values): array => [...$values, 'title' => mb_strtoupper($values['title'])]];
    $tool = new PreviewRecordTool('zz_mcp_note');

    ZzRecordServer::tool($tool, ['field' => 'title', 'values' => ['title' => 'abc']])->assertOk()->assertSee('ABC');

    expect(ZzMcpNote::count())->toBe(0)
        ->and($tool->toArray()['inputSchema'])
        ->properties->toHaveKeys(['id', 'field', 'values'])
        ->required->toBe(['field', 'values']);
});

it('previews the change of a stored record only for a record of the tenant', function (): void {
    ZzMcpNoteResource::$reactions = ['title' => fn(array $values): array => [...$values, 'title' => mb_strtoupper($values['title'])]];
    $note = ZzMcpNote::create(['title' => 'Stored']);
    $foreign = inTenant(NoerdTenant::factory()->create(), fn(): ZzMcpNote => ZzMcpNote::create(['title' => 'Foreign']));
    $tool = new PreviewRecordTool('zz_mcp_note');

    ZzRecordServer::tool($tool, ['id' => $note->id, 'field' => 'title', 'values' => ['title' => 'abc']])->assertOk()->assertSee('ABC');
    ZzRecordServer::tool($tool, ['id' => $foreign->id, 'field' => 'title', 'values' => ['title' => 'abc']])->assertHasErrors();

    expect($note->refresh()->title)->toBe('Stored');
});

it('previews no value of a field the form locks', function (): void {
    writeScreenYaml('zzmcp::zz-mcp-note-detail', ['fields' => [['field' => 'title', 'type' => 'text'], ['field' => 'created_at', 'type' => 'datetime', 'readOnly' => true]]], 'detail');
    $this->zzRegisterNotes(['created_at' => ['readOnly' => false]]);
    ZzMcpNoteResource::$reactions = ['title' => fn(): array => ['title' => 'Zz filled', 'created_at' => '2020-01-01 00:00:00']];

    ZzRecordServer::tool(new PreviewRecordTool('zz_mcp_note'), ['field' => 'title', 'values' => ['title' => 'abc']])
        ->assertOk()->assertSee('Zz filled')->assertDontSee('2020-01-01');
});

it('marks a step as destructive when a client should ask about it, and an action never as read-only', function (): void {
    zzOfferNoteSteps();
    $tools = zzNoteTools();

    expect($tools->map(fn(Tool $tool): bool => $tool->annotations()['destructiveHint'] ?? false)->filter()->keys()->all())
        ->toEqualCanonicalizing(['delete_zz_mcp_note', 'count_zz_mcp_notes', 'close_zz_mcp_note'])
        ->and($tools['count_zz_mcp_notes']->annotations())->not->toHaveKey('readOnlyHint')
        ->and($tools['touch_zz_mcp_note']->annotations())->not->toHaveKey('readOnlyHint');
});

it('offers no tool for an action no screen offers, and refuses to run it', function (): void {
    zzOfferNoteSteps();
    $note = ZzMcpNote::create(['title' => 'First']);

    expect(zzNoteTools()->keys())->toContain('touch_zz_mcp_note')->not->toContain('hidden_zz_mcp_note');

    ZzRecordServer::tool(new ResourceActionTool('zz_mcp_note', 'hidden_zz_mcp_note'), ['id' => $note->id])->assertHasErrors();
});

it('takes no input and warns of nothing for an action the resource does not have', function (): void {
    $tool = new ResourceActionTool('zz_mcp_note', 'zz_unknown');

    expect($tool->description())->toBe('')
        ->and($tool->annotations()['destructiveHint'])->toBeFalse()
        ->and((array) $tool->toArray()['inputSchema']['properties'])->toBe([]);

    ZzRecordServer::tool($tool, [])->assertHasErrors();
});

it('answers what a write says once next to the record', function (): void {
    ZzRecordServer::tool(new CreateRecordTool('zz_mcp_note'), ['title' => 'Answered'])
        ->assertOk()
        ->assertSee('Zz noted.')
        ->assertSee('zz-mcp-1');

    ZzRecordServer::tool(new DeleteRecordTool('zz_mcp_note'), ['id' => ZzMcpNote::sole()->id])->assertOk()->assertSee('Zz gone.');
});

it('creates, reads, lists, describes, changes and deletes a record', function (): void {
    ZzRecordServer::tool(new CreateRecordTool('zz_mcp_note'), ['title' => 'From the chat'])->assertOk()->assertSee('From the chat');

    $note = ZzMcpNote::sole();

    expect($note->tenant_id)->toBe($this->tenantId);

    ZzRecordServer::tool(new GetRecordTool('zz_mcp_note'), ['id' => $note->id])->assertOk()->assertSee('From the chat');
    ZzRecordServer::tool(new ListRecordsTool('zz_mcp_note'), ['search' => 'chat'])->assertOk()->assertSee('"total":1');
    ZzRecordServer::tool(new DescribeResourceTool('zz_mcp_note'))->assertOk()->assertSee('created_at');
    ZzRecordServer::tool(new UpdateRecordTool('zz_mcp_note'), ['id' => $note->id, 'title' => 'Changed'])->assertOk()->assertSee('Changed');
    ZzRecordServer::tool(new DeleteRecordTool('zz_mcp_note'), ['id' => $note->id])->assertOk();

    expect(ZzMcpNote::count())->toBe(0);
});

it('answers an invalid value and a record of another tenant as an error', function (): void {
    $foreign = inTenant(NoerdTenant::factory()->create(), fn(): ZzMcpNote => ZzMcpNote::create(['title' => 'Foreign']));

    ZzRecordServer::tool(new CreateRecordTool('zz_mcp_note'), ['title' => str_repeat('x', 60)])->assertHasErrors(['title']);
    ZzRecordServer::tool(new GetRecordTool('zz_mcp_note'), ['id' => $foreign->id])->assertHasErrors();

    expect(ZzMcpNote::acrossTenants()->sole()->id)->toBe($foreign->id);
});

it('refuses every operation the person holds no permission for', function (): void {
    $note = ZzMcpNote::create(['title' => 'Kept']);
    allowOnlyReading();

    ZzRecordServer::tool(new GetRecordTool('zz_mcp_note'), ['id' => $note->id])->assertOk();
    ZzRecordServer::tool(new CreateRecordTool('zz_mcp_note'), ['title' => 'Denied'])->assertHasErrors();
    ZzRecordServer::tool(new UpdateRecordTool('zz_mcp_note'), ['id' => $note->id, 'title' => 'Changed'])->assertHasErrors();
    ZzRecordServer::tool(new DeleteRecordTool('zz_mcp_note'), ['id' => $note->id])->assertHasErrors();

    Gate::define('noerd.object-read', fn(): bool => false);

    ZzRecordServer::tool(new GetRecordTool('zz_mcp_note'), ['id' => $note->id])->assertHasErrors();
    ZzRecordServer::tool(new ListRecordsTool('zz_mcp_note'), [])->assertHasErrors();

    expect(ZzMcpNote::acrossTenants()->sole()->title)->toBe('Kept');
});

it('serves an agent in the tenant of its run, without a tenant argument', function (): void {
    $this->zzRegisterNotes(contract: ['channels' => [ResourceContext::API, ResourceContext::MCP, ResourceContext::AGENT]]);

    $tools = zzNoteTools(ResourceContext::AGENT, $this->tenantId);

    expect($tools->keys())->toContain('list_zz_mcp_notes', 'create_zz_mcp_note')
        ->and($tools['create_zz_mcp_note']->toArray()['inputSchema']['properties'])->not->toHaveKey('tenant_id');

    ZzRecordServer::tool($tools['create_zz_mcp_note'], ['title' => 'From an agent'])->assertOk()->assertSee('From an agent');

    expect(ZzMcpNote::sole()->tenant_id)->toBe($this->tenantId);
});

it('offers an agent no tools of a resource its screens keep off the agent channel', function (): void {
    zzNoteTools(ResourceContext::AGENT, $this->tenantId);
})->throws(InvalidArgumentException::class, 'does not open the [agent] channel');

it('runs a lookup with its record and input, read-only', function (): void {
    zzOfferNoteSteps();
    $note = ZzMcpNote::create(['title' => 'Four']);
    $tool = new ResourceLookupTool('zz_mcp_note', 'count_zz_mcp_letters');

    ZzRecordServer::tool($tool, ['id' => $note->id, 'plus' => 2])->assertOk()->assertSee('"letters":6');
    ZzRecordServer::tool($tool, ['id' => $note->id])->assertHasErrors(['plus']);
    ZzRecordServer::tool($tool, ['id' => $note->id, 'plus' => 2, 'minus' => 1])->assertHasErrors(['Unknown name: minus. Allowed: plus.']);
    ZzRecordServer::tool($tool, ['id' => 999999, 'plus' => 2])->assertHasErrors();

    expect($tool->annotations()['readOnlyHint'])->toBeTrue()
        ->and($tool->description())->toBe('Counts the letters of a note.')
        ->and(array_keys($tool->toArray()['inputSchema']['properties']))->toBe(['id', 'plus']);
});

it('answers an action that says nothing with the record it changed', function (): void {
    zzOfferNoteSteps();
    $note = ZzMcpNote::create(['title' => 'Touched']);

    ZzRecordServer::tool(new ResourceActionTool('zz_mcp_note', 'touch_zz_mcp_note'), ['id' => $note->id])->assertOk()->assertSee('"title":"Touched"');
});

it('runs a dialog of a record with its input and names the one that follows as a tool', function (): void {
    zzOfferNoteSteps();
    $note = ZzMcpNote::create(['title' => 'Open']);
    $tool = new ResourceActionTool('zz_mcp_note', 'close_zz_mcp_note');

    ZzRecordServer::tool($tool, ['id' => $note->id])->assertHasErrors(['reason']);
    ZzRecordServer::tool($tool, ['id' => $note->id, 'reason' => 'Done', 'raeson' => 'x'])->assertHasErrors(['Unknown name: raeson. Allowed: reason.']);
    ZzRecordServer::tool($tool, ['id' => $note->id, 'reason' => 'Done'])->assertOk()->assertSee('Zz closed.')->assertSee('"tool":"close_zz_mcp_note"');

    expect($note->refresh()->title)->toBe('Done')
        ->and(array_keys($tool->toArray()['inputSchema']['properties']))->toBe(['id', 'reason']);
});

it('tells a client to ask the person first, and an agent that the step needs care', function (): void {
    zzOfferNoteSteps();
    $tool = new ResourceActionTool('zz_mcp_note', 'close_zz_mcp_note');

    expect($tool->description())->toBe('Closes a note. Ask the user first: Close the note for good?')
        ->and((clone $tool)->onChannel(ResourceContext::AGENT, $this->tenantId)->description())->toContain('needing care')->not->toContain('Ask the user');
});

it('counts the calls of a person against the limit of the channel', function (): void {
    config(['noerd.resources.channels.mcp.rate_limit' => 2]);

    ZzRecordServer::tool(new ListRecordsTool('zz_mcp_note'), [])->assertOk();
    ZzRecordServer::tool(new CreateRecordTool('zz_mcp_note'), ['title' => 'Second'])->assertOk();
    ZzRecordServer::tool(new CreateRecordTool('zz_mcp_note'), ['title' => 'Third'])->assertHasErrors(['Too many requests. Wait a minute and try again.']);

    expect(ZzMcpNote::count())->toBe(1);
});

it('pages, sorts and narrows a list to a view, and describes the views', function (): void {
    foreach (['Alpha', 'Beta', 'Alpine'] as $title) {
        ZzMcpNote::create(['title' => $title]);
    }

    writeScreenYaml('zzmcp::zz-mcp-notes-list', ['columns' => [['field' => 'title']]]);
    writeScreenYaml('zzmcp::zz-mcp-notes-list--dated', ['title' => 'Zz Dated', 'columns' => [['field' => 'created_at']]]);
    $this->zzRegisterNotes(contract: ['sort' => ['title']]);
    $tool = new ListRecordsTool('zz_mcp_note');

    ZzRecordServer::tool($tool, ['sort' => 'title', 'per_page' => 1, 'page' => 2])->assertOk()->assertSee('Alpine')->assertDontSee('Beta');
    ZzRecordServer::tool($tool, ['view' => 'dated'])->assertOk()->assertSee('created_at')->assertDontSee('Beta');

    expect($tool->description())->toContain('dated (Zz Dated: `search` looks in')->toContain('`sort` by title')
        ->and($tool->toArray()['inputSchema']['properties']['view']['enum'])->toContain('dated');
});

it('narrows a list by a filter expression on a column and names the searched columns', function (): void {
    // The columns of a temporary table are unknown to the schema, so a shipped resource is listed.
    writeScreenYaml('setup::setup-languages-list', ['columns' => [['field' => 'name']], 'searchableColumns' => ['name']]);
    writeScreenYaml('setup::setup-language-detail', ['fields' => [['field' => 'name', 'type' => 'text']]], 'detail');
    addTenantLanguage($this->tenantId, 'fr');
    $tool = new ListRecordsTool('noerd_language');

    $answer = $tool->handle(new Request(['column_filters' => ['name' => 'Fran']]));

    expect(array_column(json_decode((string) $answer->content(), true)['data'], 'name'))->toBe(['Français'])
        ->and($tool->description())->toContain('`search` looks in name.');
});

it('names the filters of the list in its input and narrows by them', function (): void {
    writeScreenYaml('zzmcp::zz-mcp-notes-list', [
        'columns' => [['field' => 'title']],
        'filters' => [['field' => 'title', 'label' => 'Title', 'options' => [['value' => 'Alpha', 'label' => 'Alpha'], ['value' => 'Beta', 'label' => 'Beta']]]],
    ]);
    $this->zzRegisterNotes(['title' => ['filterable' => true]]);
    ZzMcpNote::create(['title' => 'Alpha']);
    ZzMcpNote::create(['title' => 'Beta']);
    $tool = new ListRecordsTool('zz_mcp_note');

    expect($tool->toArray()['inputSchema']['properties']['filters']['properties'])->toHaveKey('title');

    ZzRecordServer::tool($tool, ['filters' => ['title' => 'Beta']])->assertOk()->assertSee('Beta')->assertDontSee('Alpha');
});

it('names the columns a list filters by and refuses any other argument', function (): void {
    writeScreenYaml('setup::setup-languages-list', ['columns' => [['field' => 'name']]]);
    writeScreenYaml('setup::setup-language-detail', ['fields' => [['field' => 'name', 'type' => 'text']]], 'detail');
    $tool = new ListRecordsTool('noerd_language');

    expect($tool->toArray()['inputSchema']['properties']['column_filters']['description'])->toContain('Columns: name');

    $refusal = fn(array $arguments): string => (string) $tool->handle(new Request($arguments))->content();

    expect($refusal(['name' => 'First']))->toContain('Unknown name: name. Allowed: search,')
        ->and($refusal(['column_filters' => ['nowhere' => 'x']]))->toContain('Unknown name: column_filters.nowhere. Allowed: name.');
});

it('describes a list with nobody signed in', function (): void {
    auth('noerd')->logout();

    expect((new ListRecordsTool('zz_mcp_note'))->toArray()['inputSchema']['properties'])
        ->toHaveKeys(['search', 'sort', 'column_filters'])
        ->not->toHaveKeys(['view', 'filters']);
});

it('describes a list whose YAML cannot be read and reports the reason', function (): void {
    Exceptions::fake();
    putScreenYaml(appConfigsPath('zzmcp/lists/zz-mcp-notes-list.yml'), 'columns: [');

    expect((new ListRecordsTool('zz_mcp_note'))->toArray())
        ->description->toContain('Lists the note records')
        ->inputSchema->properties->toHaveKeys(['search', 'sort', 'column_filters'])
        ->inputSchema->properties->not->toHaveKeys(['view', 'filters']);
    Exceptions::assertReported(ParseException::class);
});
