<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passport\Passport;
use Noerd\Enums\Profile;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Enums\McpRequestStatus;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Middleware\ProfileMiddleware;
use Noerd\Models\NoerdApp;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * @param  array<string, mixed>  $overrides
 */
function zzMcpLogRow(int $tenantId, array $overrides = []): McpRequest
{
    return inTenant($tenantId, fn(): McpRequest => McpRequest::create([
        'method' => 'tools/call',
        'tool' => 'zz_echo',
        'status' => McpRequestStatus::Ok,
        'http_status' => 200,
        'duration_ms' => 12,
        ...$overrides,
    ]));
}

/**
 * An access token of the client with its refresh token.
 */
function zzAccessToken(int $userId, string $clientId): string
{
    $id = bin2hex(random_bytes(20));

    Passport::tokenModel()::query()->forceCreate([
        'id' => $id,
        'user_id' => $userId,
        'client_id' => $clientId,
        'scopes' => ['mcp:use'],
        'revoked' => false,
        'expires_at' => now()->addDay(),
    ]);
    Passport::refreshTokenModel()::query()->forceCreate([
        'id' => bin2hex(random_bytes(20)),
        'access_token_id' => $id,
        'revoked' => false,
        'expires_at' => now()->addMonth(),
    ]);

    return $id;
}

beforeEach(function (): void {
    $this->zzRegisterServer();

    writeScreenYaml('noerd-mcp::mcp-requests-list', ['access' => 'admin', 'openRecord' => ['as' => 'show'], 'columns' => [['field' => 'tool', 'recordTitle' => true]]]);
    writeScreenYaml('noerd-mcp::mcp-request-detail', ['access' => 'admin', 'fields' => [['field' => 'tool', 'type' => 'text', 'readOnly' => true], ['field' => 'arguments_json', 'type' => 'textarea', 'readOnly' => true]]], 'detail');
    StaticConfigHelper::flushRuntimeCaches();
});

it('keeps the access log closed to people who are no administrator', function (string $route): void {
    $user = createNoerdUserForApp(self::ZZ_APP, profile: Profile::User);
    $row = zzMcpLogRow((int) $user->selected_tenant_id);
    $this->actingAs($user, NoerdAuth::GUARD);

    $this->get(route($route, ['modelId' => $row->id]))->assertForbidden();
})->with([
    'the list' => 'noerd-mcp.requests.index',
    'an entry' => 'noerd-mcp.requests.show',
]);

it('shows an admin the access log of the own tenant only', function (): void {
    // Created first: the fixture selects the tenant of the user it creates.
    $other = createNoerdUserForApp(self::ZZ_APP);
    $admin = createNoerdUserForApp(self::ZZ_APP, profile: Profile::Admin);
    $this->actingAs($admin, NoerdAuth::GUARD);

    zzMcpLogRow((int) $admin->selected_tenant_id, ['tool' => 'own_tool']);
    zzMcpLogRow((int) $other->selected_tenant_id, ['tool' => 'foreign_tool']);

    $this->get(route('noerd-mcp.requests.index'))
        ->assertOk()
        ->assertSee('own_tool')
        ->assertDontSee('foreign_tool')
        ->assertInertia(fn(Assert $page) => $page
            ->component('noerd-mcp/McpRequestsList')
            ->has('list.rows', 1));
});

it('shows a log entry with its arguments, read-only', function (): void {
    $admin = createNoerdUserForApp(self::ZZ_APP, profile: Profile::Admin);
    $row = zzMcpLogRow((int) $admin->selected_tenant_id, ['arguments' => ['customer' => 'Müller GmbH']]);
    $this->actingAs($admin, NoerdAuth::GUARD);

    $url = route('noerd-mcp.requests.show', ['modelId' => $row->id]);

    $this->get($url)
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('noerd-mcp/McpRequestDetail')
            ->where('detail.record.tool', 'zz_echo')
            ->where('detail.record.arguments_json', fn(string $json): bool => str_contains($json, 'Müller GmbH'))
            ->where('detail.page.readOnly', true)
            ->where('detail.page.canSave', false)
            ->where('detail.page.canDelete', false)
            ->where('detail.urls.save', null));

    expect(Route::has('noerd-mcp.requests.edit'))->toBeFalse()
        ->and(Route::has('noerd-mcp.requests.update'))->toBeFalse()
        ->and(Route::has('noerd-mcp.requests.destroy'))->toBeFalse();

    $this->put($url, ['record' => ['tool' => 'changed']])->assertMethodNotAllowed();
    $this->delete($url)->assertMethodNotAllowed();

    expect($row->refresh()->tool)->toBe('zz_echo');
});

it('shows a person the MCP address, the modules and their clients, and disconnects one', function (): void {
    $someoneElse = createNoerdUserForApp(self::ZZ_APP);
    $user = createNoerdUserForApp(self::ZZ_APP);
    $client = $this->zzClient('Claude');
    $ownToken = zzAccessToken($user->id, $client->id);
    $foreignToken = zzAccessToken($someoneElse->id, $client->id);

    $this->actingAs($user, NoerdAuth::GUARD);

    $this->get(route('noerd-mcp.connectors'))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('noerd-mcp/McpConnectors')
            ->has('custom.tools.disconnect')
            ->where('url', url('mcp'))
            ->where('modules.0.label', 'Zz Echo')
            ->has('connectors', 1)
            ->where('connectors.0.name', 'Claude'));

    $this->postJson(route('noerd-mcp.connectors.tool', ['tool' => 'disconnect']), ['client_id' => $client->id])
        ->assertOk()
        ->assertJsonPath('flash.message', __('Disconnected'));

    expect(Passport::tokenModel()::find($ownToken)->revoked)->toBeTrue()
        ->and(Passport::refreshTokenModel()::query()->where('access_token_id', $ownToken)->value('revoked'))->toBeTruthy()
        ->and(Passport::tokenModel()::find($foreignToken)->revoked)->toBeFalse();

    $this->get(route('noerd-mcp.connectors'))
        ->assertInertia(fn(Assert $page) => $page->has('connectors', 0));
});

it('lists a client while its refresh token lives', function (): void {
    $user = createNoerdUserForApp(self::ZZ_APP);
    $client = $this->zzClient('Claude');
    $token = zzAccessToken($user->id, $client->id);
    Passport::tokenModel()::query()->whereKey($token)->update(['expires_at' => now()->subHour()]);

    $this->actingAs($user, NoerdAuth::GUARD);

    $this->get(route('noerd-mcp.connectors'))
        ->assertInertia(fn(Assert $page) => $page->has('connectors', 1)->where('connectors.0.name', 'Claude'));

    Passport::refreshTokenModel()::query()->where('access_token_id', $token)->update(['expires_at' => now()->subMinute()]);

    $this->get(route('noerd-mcp.connectors'))
        ->assertInertia(fn(Assert $page) => $page->has('connectors', 0));
});

it('does not name a module whose app the person may not use', function (): void {
    $this->actingAs(createNoerdUserForApp('ZZOTHER'), NoerdAuth::GUARD);

    $this->get(route('noerd-mcp.connectors'))
        ->assertInertia(fn(Assert $page) => $page
            ->where('url', url('mcp'))
            ->has('modules', 0));
});

it('names the app of an open resource that comes without a server of its own', function (): void {
    $this->zzScreens('mcp-note', ['title' => 'text']);
    $this->zzScreenAccess('mcp-note', ['apps' => ['ZZOTHER']]);
    $this->zzRegisterNotes();
    $user = createNoerdUserForApp('ZZOTHER');
    NoerdApp::query()->namedAny(['ZZOTHER'])->update(['title' => 'Zz Other']);
    $this->actingAs($user, NoerdAuth::GUARD);

    $this->get(route('noerd-mcp.connectors'))
        ->assertInertia(fn(Assert $page) => $page
            ->has('modules', 1)
            ->where('modules.0.label', 'Zz Other'));

    $this->actingAs(createNoerdUserForApp('ZZTHIRD'), NoerdAuth::GUARD);

    $this->get(route('noerd-mcp.connectors'))
        ->assertInertia(fn(Assert $page) => $page->has('modules', 0));
});

it('shows the connectors as a page of the profile area', function (): void {
    $this->actingAs(createNoerdUserForApp(self::ZZ_APP), NoerdAuth::GUARD);

    $this->get(route('noerd-mcp.connectors'))->assertOk();

    expect(TenantHelper::getSelectedApp())->toBe(ProfileMiddleware::APP);
});

it('shows the connectors while an administrator is signed in as the person', function (): void {
    $this->actingAs(createNoerdUserForApp(self::ZZ_APP), NoerdAuth::GUARD);

    $this->withSession(['impersonating_from' => 999])->get(route('noerd-mcp.connectors'))->assertOk();
});
