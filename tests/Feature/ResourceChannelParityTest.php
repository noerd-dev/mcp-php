<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Mcp\Resources\Tools\CreateRecordTool;
use Noerd\Mcp\Resources\Tools\DeleteRecordTool;
use Noerd\Mcp\Resources\Tools\GetRecordTool;
use Noerd\Mcp\Resources\Tools\UpdateRecordTool;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\Fixtures\ZzRecordServer;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Noerd\Resources\Api\MembershipTokens;
use Noerd\Resources\ModelResource;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRegistry;
use Noerd\Services\PicklistRegistryService;
use Noerd\Traits\NoerdModel;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

class ZzParityNote extends Model
{
    use NoerdModel;

    protected $table = 'zz_parity_notes';

    protected $guarded = [];
}

class ZzParityNoteResource extends ModelResource
{
    /** @var (Closure(array<string, mixed>, ?string): array<string, mixed>)|null */
    public static ?Closure $rules = null;

    protected string|false|null $detailYaml = 'zzmcp::zz-parity-note-detail';

    protected string|false|null $listYaml = 'zzmcp::zz-parity-notes-list';

    public static function model(): string
    {
        return ZzParityNote::class;
    }

    public function detailLayout(array $layout, array $query, ?string $modelId): array
    {
        return self::$rules === null ? $layout : (self::$rules)($layout, $modelId);
    }
}

const ZZ_PARITY_NOTE = [
    'plural' => 'zz_parity_notes',
    'label' => 'note',
    'channels' => ['api', 'mcp'],
    'fields' => [
        'title' => ['type' => 'string', 'required' => true, 'max' => 20],
        'email' => ['type' => 'string', 'nullable' => true, 'format' => 'email'],
        'parent_id' => ['type' => 'reference', 'resource' => 'zz_parity_note', 'nullable' => true],
        'created_at' => ['type' => 'datetime', 'readOnly' => true],
    ],
];

/**
 * The fields the tool asks a client for and those it requires.
 *
 * @param  class-string<Tool>  $toolClass
 * @return array{0: list<string>, 1: list<string>}
 */
function zzParityOffered(string $toolClass, string $channel = ResourceContext::MCP): array
{
    $schema = (new $toolClass('zz_parity_note'))->onChannel($channel, test()->tenantId)->toArray()['inputSchema'];

    return [array_values(array_intersect(array_keys((array) $schema['properties']), ['title', 'email', 'parent_id', 'custom_attributes'])), $schema['required'] ?? []];
}

/**
 * @param  array<string, array<string, mixed>>  $fields
 * @param  array<string, mixed>  $form
 */
function zzParityForm(array $fields, array $form = []): void
{
    writeScreenYaml('zzmcp::zz-parity-note-detail', [
        'fields' => array_map(fn(string $name, array $field): array => ['field' => $name, 'type' => 'text', ...$field], array_keys($fields), $fields),
        ...$form,
    ], 'detail');
    StaticConfigHelper::flushRuntimeCaches();
    app(ResourceRegistry::class)->register(ZzParityNoteResource::class, 'zz_parity_note', [...ZZ_PARITY_NOTE, 'channels' => ['api', 'mcp', 'agent']]);
}

beforeEach(function (): void {
    $this->user = actingAsNoerdUserForApp('ZZPARITY');
    $this->tenantId = (int) $this->user->selected_tenant_id;
    $this->zzScreens('parity-note', ['title' => 'text', 'email' => 'text', 'parent_id' => 'number']);
    $this->user->userSetting()->updateOrCreate([], ['selected_tenant_id' => $this->tenantId]);

    // Plain DDL would end the test's transaction in MySQL, so the table is a temporary one.
    Schema::create('zz_parity_notes', function (Blueprint $table): void {
        $table->temporary();
        $table->id();
        $table->foreignId('tenant_id');
        $table->string('title');
        $table->string('email')->nullable();
        $table->foreignId('parent_id')->nullable();
        $table->json('custom_attributes')->nullable();
        $table->timestamps();
    });

    app(ResourceRegistry::class)->register(ZzParityNoteResource::class, 'zz_parity_note', ZZ_PARITY_NOTE);
    ZzRecordServer::$types = ['zz_parity_note'];
    $this->zzPassportKeys();

    Route::middleware('noerd')->group(fn() => Route::noerd('zz-parity-notes', ZzParityNoteResource::class));
    app('router')->getRoutes()->refreshNameLookups();

    // Every channel answers a payload with [the stored values, the refused fields].
    $this->channels = [
        'screen' => function (array $payload, ?int $id = null): array {
            $headers = ['X-Noerd-Frame' => 'modal', 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
            $this->actingAs($this->user, NoerdAuth::GUARD);
            $response = $id === null
                ? $this->postJson('/zz-parity-notes', ['record' => $payload], $headers)
                : $this->putJson("/zz-parity-notes/{$id}", ['record' => $payload], $headers);
            $errors = array_keys((array) $response->json('errors', []));
            $savedId = $response->isSuccessful() && preg_match('#/(\d+)/edit#', (string) $response->json('redirect'), $match) === 1 ? (int) $match[1] : null;

            return [$errors === [] && $savedId ? ZzParityNote::find($savedId)?->only(['title', 'email', 'parent_id']) : null, $errors];
        },
        'rest' => function (array $payload, ?int $id = null): array {
            $this->withToken((string) MembershipTokens::issue($this->user, $this->tenantId));
            $response = $id === null ? $this->postJson('/api/resources/zz_parity_notes', $payload) : $this->putJson("/api/resources/zz_parity_notes/{$id}", $payload);
            $errors = array_keys((array) $response->json('errors', []));

            return [$response->isSuccessful() ? collect($response->json('data'))->only(['title', 'email', 'parent_id'])->all() : null, $response->status() === 409 ? ['version'] : $errors];
        },
        'mcp' => function (array $payload, ?int $id = null): array {
            $tool = $id === null ? new CreateRecordTool('zz_parity_note') : new UpdateRecordTool('zz_parity_note');
            $response = ZzRecordServer::tool($tool, $id === null ? $payload : ['id' => $id, ...$payload]);

            try {
                $response->assertHasNoErrors();

                return [ZzParityNote::query()->latest('id')->first()?->only(['title', 'email', 'parent_id']), []];
            } catch (Throwable) {
                return [null, ['refused']];
            }
        },
    ];
});

afterEach(function (): void {
    ZzRecordServer::$types = ['zz_mcp_note'];
    ZzParityNoteResource::$rules = null;
});

it('creates the same record on every channel', function (string $channel): void {
    [$values, $errors] = ($this->channels[$channel])(['title' => 'Same', 'email' => 'same@example.test']);

    expect($errors)->toBe([])
        ->and($values)->toBe(['title' => 'Same', 'email' => 'same@example.test', 'parent_id' => null]);
})->with(['screen', 'rest', 'mcp']);

it('refuses the same invalid input on every channel', function (string $channel, array $payload, string $field): void {
    [$values, $errors] = ($this->channels[$channel])($payload);

    expect($values)->toBeNull()
        ->and(ZzParityNote::count())->toBe(0);

    // MCP answers a refusal as one error text; REST and the screen name the field.
    if ($channel !== 'mcp') {
        expect($errors)->toContain($field);
    }
})->with(['screen', 'rest', 'mcp'])->with([
    'a value over the hard limit' => [['title' => str_repeat('x', 21)], 'title'],
    'an invalid e-mail address' => [['title' => 'T', 'email' => 'no address'], 'email'],
]);

it('refuses a reference to a record of another tenant on every channel', function (string $channel): void {
    $foreign = inTenant(NoerdTenant::factory()->create(), fn(): ZzParityNote => ZzParityNote::create(['title' => 'Foreign']));

    [$values, $errors] = ($this->channels[$channel])(['title' => 'Child', 'parent_id' => $foreign->id]);

    expect($values)->toBeNull();

    if ($channel !== 'mcp') {
        expect($errors)->toContain('parent_id');
    }
})->with(['screen', 'rest', 'mcp']);

it('refuses a stale version on every channel that sends one', function (string $channel): void {
    $note = ZzParityNote::create(['title' => 'First']);
    $version = $note->updated_at->format(DATE_ATOM);
    $note->forceFill(['title' => 'Changed elsewhere', 'updated_at' => now()->addMinute()])->save();

    [$values, $errors] = ($this->channels[$channel])(['title' => 'Mine', 'version' => $version], $note->id);

    expect($values)->toBeNull()
        ->and($errors)->not->toBe([])
        ->and($note->refresh()->title)->toBe('Changed elsewhere');
})->with(['rest', 'mcp']);

it('reads the same values on REST and MCP', function (): void {
    $note = ZzParityNote::create(['title' => 'Read', 'email' => 'read@example.test']);

    $rest = $this->withToken((string) MembershipTokens::issue($this->user, $this->tenantId))
        ->getJson("/api/resources/zz_parity_notes/{$note->id}")->assertOk()->json('data');

    ZzRecordServer::tool(new GetRecordTool('zz_parity_note'), ['id' => $note->id])
        ->assertOk()
        ->assertSee('"title":"Read"')
        ->assertSee('"version":"' . str_replace('/', '\\/', $rest['version']) . '"');

    expect($rest['title'])->toBe('Read');
});

it('refuses what the form of the record locks on every channel', function (string $channel): void {
    $note = ZzParityNote::create(['title' => 'Locked', 'email' => 'a@example.test']);
    ZzParityNoteResource::$rules = fn(array $layout, ?string $modelId): array => [...$layout, 'fields' => array_map(
        fn(array $field): array => $field['field'] === 'title' && $modelId === (string) $note->id ? [...$field, 'readOnly' => true] : $field,
        $layout['fields'],
    )];

    [, $errors] = ($this->channels[$channel])(['title' => 'Changed'], $note->id);

    // The screen sends only the fields its form writes, so it has nothing to refuse.
    expect($note->refresh()->title)->toBe('Locked')
        ->and($errors === [])->toBe($channel === 'screen');

    ($this->channels[$channel])(['email' => 'b@example.test'], $note->id);

    expect($note->refresh()->email)->toBe('b@example.test');
})->with(['screen', 'rest', 'mcp']);

it('changes and deletes no record of a locked form on any channel', function (string $channel): void {
    $note = ZzParityNote::create(['title' => 'Locked']);
    ZzParityNoteResource::$rules = fn(array $layout): array => [...$layout, 'readOnly' => true];

    ($this->channels[$channel])(['title' => 'Changed'], $note->id);

    match ($channel) {
        'screen' => $this->deleteJson("/zz-parity-notes/{$note->id}")->assertForbidden(),
        'rest' => $this->deleteJson("/api/resources/zz_parity_notes/{$note->id}")->assertForbidden(),
        'mcp' => ZzRecordServer::tool(new DeleteRecordTool('zz_parity_note'), ['id' => $note->id])->assertHasErrors(),
    };

    expect($note->fresh()?->title)->toBe('Locked');
})->with(['screen', 'rest', 'mcp']);

it('writes no field the form of the record drops on any channel', function (string $channel): void {
    $note = ZzParityNote::create(['title' => 'First', 'email' => 'a@example.test']);
    ZzParityNoteResource::$rules = fn(array $layout): array => [...$layout, 'fields' => array_values(array_filter(
        $layout['fields'],
        fn(array $field): bool => $field['field'] !== 'email',
    ))];

    ($this->channels[$channel])(['email' => 'b@example.test'], $note->id);

    expect($note->refresh()->email)->toBe('a@example.test');
})->with(['screen', 'rest', 'mcp']);

it('takes only a choice its picklist offers on every channel', function (string $channel): void {
    app(PicklistRegistryService::class)->register('zzParityTitles', fn(): array => ['first' => 'First', 'second' => 'Second']);
    ZzParityNoteResource::$rules = fn(array $layout): array => [...$layout, 'fields' => array_map(
        fn(array $field): array => $field['field'] === 'title' ? [...$field, 'type' => 'select', 'options' => ['picklist' => 'zzParityTitles']] : $field,
        $layout['fields'],
    )];

    [$values, $errors] = ($this->channels[$channel])(['title' => 'third']);

    expect($values)->toBeNull()
        ->and($errors)->not->toBe([])
        ->and(ZzParityNote::count())->toBe(0);

    ($this->channels[$channel])(['title' => 'second']);

    expect(ZzParityNote::query()->pluck('title')->all())->toBe(['second']);
})->with(['screen', 'rest', 'mcp']);

it('asks a client for no field the form locks, not even a required one', function (string $channel): void {
    zzParityForm(['title' => ['readOnly' => true], 'email' => [], 'parent_id' => ['readOnly' => true, 'showIf' => 'email']]);

    expect(zzParityOffered(CreateRecordTool::class, $channel))->toBe([['email'], []])
        ->and(zzParityOffered(UpdateRecordTool::class, $channel)[0])->toBe(['email']);
})->with([ResourceContext::MCP, ResourceContext::AGENT]);

it('locks a field that one of its two variants locks', function (): void {
    writeScreenYaml('zzmcp::zz-parity-note-detail', ['fields' => [
        ['field' => 'title', 'type' => 'text'],
        ['field' => 'email', 'type' => 'text', 'showIf' => 'parent_id'],
        ['field' => 'email', 'type' => 'text', 'showIfNot' => 'parent_id', 'readOnly' => true],
    ]], 'detail');
    StaticConfigHelper::flushRuntimeCaches();
    $note = ZzParityNote::create(['title' => 'First', 'email' => 'a@example.test', 'parent_id' => 1]);

    ZzRecordServer::tool(new UpdateRecordTool('zz_parity_note'), ['id' => $note->id, 'email' => 'b@example.test'])->assertHasErrors();

    expect(zzParityOffered(CreateRecordTool::class)[0])->toBe(['title'])
        ->and(zzParityOffered(UpdateRecordTool::class)[0])->toBe(['title']);
});

it('starts a locked required field with its default and refuses another value', function (): void {
    zzParityForm(['title' => ['readOnly' => true, 'default' => 'Zz start'], 'email' => []]);

    ZzRecordServer::tool(new CreateRecordTool('zz_parity_note'), ['email' => 'a@example.test'])->assertOk()->assertSee('Zz start');
    ZzRecordServer::tool(new CreateRecordTool('zz_parity_note'), ['title' => 'Zz start'])->assertOk();
    ZzRecordServer::tool(new CreateRecordTool('zz_parity_note'), ['title' => 'Other'])->assertHasErrors();

    expect(ZzParityNote::query()->pluck('title')->unique()->all())->toBe(['Zz start']);
});

it('asks a create and an update each for what their own form leaves open', function (): void {
    ZzParityNoteResource::$rules = fn(array $layout, ?string $modelId): array => [...$layout, 'fields' => array_map(
        fn(array $field): array => $field['field'] === ($modelId === null ? 'email' : 'title') ? [...$field, 'readOnly' => true] : $field,
        $layout['fields'],
    )];
    $note = ZzParityNote::create(['title' => 'First']);

    expect(zzParityOffered(CreateRecordTool::class)[0])->toBe(['title', 'parent_id'])
        ->and(zzParityOffered(UpdateRecordTool::class)[0])->toContain('email');

    ZzRecordServer::tool(new UpdateRecordTool('zz_parity_note'), ['id' => $note->id, 'email' => 'b@example.test'])->assertOk();
    ZzRecordServer::tool(new UpdateRecordTool('zz_parity_note'), ['id' => $note->id, 'title' => 'Other'])->assertHasErrors();
});

it('asks only a create for the parent of the form', function (): void {
    zzParityForm(['title' => []], ['scopes' => [['field' => 'parent_id']]]);

    expect(zzParityOffered(CreateRecordTool::class)[0])->toBe(['title', 'parent_id'])
        ->and(zzParityOffered(UpdateRecordTool::class)[0])->toBe(['title']);
});

it('asks no update for a field while the form only shows its records', function (): void {
    zzParityForm(['title' => []], ['readOnly' => true]);

    expect(zzParityOffered(UpdateRecordTool::class)[0])->toBe([]);
});

it('asks for the custom attributes while the form writes one of them', function (array $second, array $offered): void {
    zzParityForm(['title' => [], 'custom_attributes.shelf' => ['readOnly' => true], 'custom_attributes.color' => $second]);

    expect(zzParityOffered(CreateRecordTool::class)[0])->toBe($offered)
        ->and(zzParityOffered(UpdateRecordTool::class)[0])->toBe($offered);
})->with([
    'one is written' => [[], ['title', 'custom_attributes']],
    'all are locked' => [['readOnly' => true], ['title']],
]);
