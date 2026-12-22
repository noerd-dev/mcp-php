<?php

declare(strict_types=1);

use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Passport;
use Laravel\Passport\TransientToken;
use Noerd\Enums\Profile;
use Noerd\Mcp\Models\McpUser;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Mcp\Services\McpConnectorsService;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdLogin;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Services\ImpersonationService;
use Noerd\Services\SignInBlockerRegistryService;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

const ZZ_MCP_REDIRECT = 'https://claude.ai/api/mcp/auth_callback';

/**
 * @param  array<string, string|null>  $changes  null leaves a parameter out
 */
function zzAuthorizeUrl(string $clientId, array $changes = []): string
{
    return '/oauth/authorize?' . http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => ZZ_MCP_REDIRECT,
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'state' => 'zz',
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
        ...$changes,
    ]);
}

/**
 * The fields the consent screen posts back.
 *
 * @return array<string, mixed>
 */
function zzConsentFields(NoerdUser $user, string $url): array
{
    return test()->actingAs($user, 'noerd')->get($url)->assertOk()->inertiaProps('fields');
}

function zzRegisteredClientId(): string
{
    return test()->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [ZZ_MCP_REDIRECT]])->assertSuccessful()->json('client_id');
}

/**
 * A person whose sign-in is in the history; `actingAs()` alone writes none.
 *
 * @param  array<string, mixed>  $login
 */
function zzSignedInPerson(string $app, array $login = []): NoerdUser
{
    $user = createNoerdUserForApp($app);
    NoerdLogin::factory()->create(['user_id' => $user->id, ...$login]);

    return $user;
}

/**
 * Walks through the consent and answers the tokens the client gets.
 *
 * @return array{access_token: string, refresh_token: string}
 */
function zzIssuedTokens(NoerdUser $user, string $clientId): array
{
    $verifier = str_repeat('v', 64);
    $challenge = mb_rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $fields = zzConsentFields($user, zzAuthorizeUrl($clientId, ['code_challenge' => $challenge]));

    $location = (string) test()->post(route('passport.authorizations.approve'), $fields)->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $answer);

    $tokens = test()->postJson('/oauth/token', [
        'grant_type' => 'authorization_code',
        'client_id' => $clientId,
        'redirect_uri' => ZZ_MCP_REDIRECT,
        'code' => $answer['code'],
        'code_verifier' => $verifier,
    ])->assertOk()->json();

    Auth::forgetGuards();

    return $tokens;
}

function zzIssuedToken(NoerdUser $user, string $clientId): string
{
    return zzIssuedTokens($user, $clientId)['access_token'];
}

function zzRenew(string $refreshToken, string $clientId): TestResponse
{
    return test()->postJson('/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken, 'client_id' => $clientId]);
}

beforeEach(function (): void {
    $this->zzRegisterServer();
});

it('sends a guest on the consent screen to the noerd login and back', function (): void {
    $this->get(zzAuthorizeUrl((string) $this->zzClient('Claude')->id))->assertRedirect(route('noerd.login'));

    expect(session('url.intended'))->toContain('/oauth/authorize');
});

it('shows a person signed in to noerd the consent screen', function (): void {
    $client = $this->zzClient('Claude');
    $user = zzSignedInPerson(self::ZZ_APP);

    $this->actingAs($user, 'noerd')
        ->get(zzAuthorizeUrl((string) $client->id))
        ->assertOk()
        ->assertInertia(fn(AssertableInertia $page) => $page
            ->component('noerd-mcp/Authorize')
            ->where('title', __('Authorize :name', ['name' => 'Claude']))
            ->where('account', $user->loginName())
            ->where('redirectUri', 'https://claude.ai/api/mcp/auth_callback')
            ->has('app.branding')
            ->has('fields._token'));

    expect(Route::getRoutes()->getByName('passport.authorizations.approve')->gatherMiddleware())->toContain('auth:noerd');
});

it('leads back to the client with what the person decided on the consent screen', function (bool $allowed, string $answer): void {
    $fields = zzConsentFields(zzSignedInPerson(self::ZZ_APP), zzAuthorizeUrl((string) $this->zzClient('Claude')->id));

    $response = $allowed ? $this->post(route('passport.authorizations.approve'), $fields) : $this->delete(route('passport.authorizations.deny'), $fields);

    expect($response->assertRedirect()->headers->get('Location'))->toStartWith(ZZ_MCP_REDIRECT . '?')->toContain($answer)->toContain('state=zz');
})->with([
    'allowed' => [true, 'code='],
    'denied' => [false, 'error=access_denied'],
]);

it('loads the consent as a page of its own when the sign-in leads to it', function (): void {
    $url = url(zzAuthorizeUrl((string) $this->zzClient('Claude')->id));

    $this->actingAs(zzSignedInPerson(self::ZZ_APP), 'noerd')
        ->get($url, ['X-Inertia' => 'true'])
        ->assertConflict()
        ->assertHeader('X-Inertia-Location');
});

it('publishes the OAuth discovery of the MCP servers', function (): void {
    $this->getJson('/.well-known/oauth-authorization-server')
        ->assertOk()
        ->assertJsonPath('authorization_endpoint', route('passport.authorizations.authorize'))
        ->assertJsonPath('registration_endpoint', route('mcp.oauth.register'));
});

it('refuses the consent while an administrator is signed in as the person', function (): void {
    $client = $this->zzClient('Claude');
    $admin = createNoerdUserForApp(self::ZZ_APP, profile: Profile::Admin);
    $target = NoerdUser::factory()->create();
    NoerdTenant::query()->findOrFail($admin->selected_tenant_id)->addMember($target, Profile::User->value);
    NoerdTenant::factory()->create()->addMember($target, Profile::User->value);

    $this->actingAs($admin, 'noerd');
    ImpersonationService::start($target);

    $this->get(zzAuthorizeUrl((string) $client->id))->assertForbidden();
    $this->post('/oauth/authorize', ['state' => 'zz', 'client_id' => $client->id, 'auth_token' => 'zz'])->assertForbidden();
    $this->post('/oauth/token/refresh')->assertForbidden();

    foreach (NoerdMcpServiceProvider::CONSENT_ROUTES as $name) {
        expect(Route::getRoutes()->getByName($name)?->gatherMiddleware())->toContain('noerd.no-impersonation');
    }
});

it('offers no device flow, only the authorization code flow', function (): void {
    expect(Passport::$deviceCodeGrantEnabled)->toBeFalse()
        ->and(Route::has('passport.device'))->toBeFalse()
        ->and(Route::has('passport.device.code'))->toBeFalse();
});

it('registers a client only with a redirect URI below an allowed domain', function (): void {
    $this->postJson('/oauth/register', [
        'client_name' => 'Elsewhere',
        'redirect_uris' => ['https://attacker.example/callback'],
    ])->assertBadRequest();

    expect(zzRegisteredClientId())->not->toBe('');
});

it('keeps its own list of domains beside a published config that allows every one', function (): void {
    $path = sys_get_temp_dir() . '/' . uniqid('zz-mcp-config-');
    File::makeDirectory($path);
    File::put($path . '/mcp.php', '<?php return [];');
    $original = $this->app->configPath();
    $this->app->useConfigPath($path);

    try {
        config(['mcp.redirect_domains' => ['*']]);
        (new NoerdMcpServiceProvider($this->app))->register();
        expect(config('mcp.redirect_domains'))->toBe(config('noerd-mcp.oauth.redirect_domains'));

        config(['mcp.redirect_domains' => ['https://own.example']]);
        (new NoerdMcpServiceProvider($this->app))->register();
        expect(config('mcp.redirect_domains'))->toBe(['https://own.example']);
    } finally {
        $this->app->useConfigPath($original);
        File::deleteDirectory($path);
    }
});

it('ties a client that registered itself to the accounts of noerd', function (): void {
    expect(Passport::client()->newQuery()->findOrFail(zzRegisteredClientId())->provider)->toBe(NoerdMcpServiceProvider::USER_PROVIDER);
});

it('refuses a token without the scope of the endpoint', function (): void {
    $user = McpUser::query()->findOrFail(createNoerdUserForApp(self::ZZ_APP)->id);
    Passport::actingAs($user, [], NoerdMcpServiceProvider::GUARD, $this->zzClient());

    $this->zzRpc('tools/list')->assertUnauthorized();
});

it('names what a client may do in the language of the person', function (string $locale): void {
    app()->setLocale($locale);

    expect(__(Passport::scopesFor([NoerdMcpServiceProvider::SCOPE])[0]->description))->not->toBe('Use MCP server');
})->with(['de', 'es', 'fr']);

it('gives an MCP client that names no scope the one of the endpoint, and no other client', function (?string $provider, array $scopes): void {
    $this->actingAs(zzSignedInPerson(self::ZZ_APP), 'noerd')
        ->get(zzAuthorizeUrl((string) $this->zzClient(provider: $provider)->id, ['scope' => null]))
        ->assertInertia(fn(AssertableInertia $page) => $page->where('scopes', $scopes));

    expect(Passport::defaultScopes())->toBe([]);
})->with([
    'an MCP client' => [NoerdMcpServiceProvider::USER_PROVIDER, ['Use MCP server']],
    'a client of the host' => [null, []],
]);

it('issues a registered client a token that opens the endpoint', function (): void {
    $user = zzSignedInPerson(self::ZZ_APP);
    $this->withToken(zzIssuedToken($user, zzRegisteredClientId()))->zzRpc('tools/list')->assertOk();
});

it('refuses a token of a client of the host, whose user may only share the id', function (): void {
    $user = zzSignedInPerson(self::ZZ_APP);

    $this->withToken(zzIssuedToken($user, (string) $this->zzClient(provider: null)->id))->zzRpc('tools/list')->assertUnauthorized();
});

it('refuses the session cookie of the host, which carries no token', function (): void {
    $user = McpUser::query()->findOrFail(createNoerdUserForApp(self::ZZ_APP)->id);
    Auth::guard(NoerdMcpServiceProvider::GUARD)->setUser($user->withAccessToken(new TransientToken()));

    $this->zzRpc('tools/list')->assertUnauthorized();
});

it('asks the noerd user for the consent, also when the host runs Passport on its own guard', function (): void {
    config(['passport.guard' => 'web']);
    $user = zzSignedInPerson(self::ZZ_APP);
    $url = zzAuthorizeUrl((string) $this->zzClient()->id);

    $this->actingAs(NoerdUser::factory()->create(), 'web')->get($url)->assertRedirect(route('noerd.login'));
    $this->actingAs($user, 'noerd')->get($url)->assertInertia(fn(AssertableInertia $page) => $page->where('account', $user->loginName()));
});

it('leaves the tokens of an OAuth client of the host alone', function (?string $provider): void {
    $user = createNoerdUserForApp(self::ZZ_APP);
    $own = $this->zzClient('Claude');

    foreach ([$own, $this->zzClient('Host client', $provider)] as $client) {
        Passport::tokenModel()::query()->forceCreate(['id' => 'zz-' . $client->id, 'user_id' => $user->id, 'client_id' => $client->id, 'scopes' => [], 'revoked' => false, 'expires_at' => now()->addHour()]);
    }

    expect(array_column(app(McpConnectorsService::class)->forUser($user->id), 'name'))->toBe(['Claude']);

    app(McpConnectorsService::class)->disconnectAll($user->id);

    expect(Passport::tokenModel()::query()->where('revoked', true)->pluck('id')->all())->toBe(['zz-' . $own->id]);
})->with([
    'without a provider' => null,
    'of another provider' => 'users',
]);

it('ends every connection of a person whose password changes, and only theirs', function (): void {
    $user = createNoerdUserForApp(self::ZZ_APP);
    $other = createNoerdUserForApp(self::ZZ_APP);
    $client = $this->zzClient();

    foreach ([$user, $other] as $person) {
        Passport::tokenModel()::query()->forceCreate(['id' => 'zz-' . $person->id, 'user_id' => $person->id, 'client_id' => $client->id, 'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addHour()]);
        Passport::refreshTokenModel()::query()->forceCreate(['id' => 'zzr-' . $person->id, 'access_token_id' => 'zz-' . $person->id, 'revoked' => false, 'expires_at' => now()->addDay()]);
        Passport::authCodeModel()::query()->forceCreate(['id' => 'zzc-' . $person->id, 'user_id' => $person->id, 'client_id' => $client->id, 'scopes' => '["mcp:use"]', 'revoked' => false, 'expires_at' => now()->addMinutes(5)]);
    }

    $user->update(['name' => 'Renamed']);
    expect(Passport::tokenModel()::query()->where('revoked', true)->count())->toBe(0);

    $user->update(['password' => Hash::make('another-password')]);

    foreach ([Passport::tokenModel(), Passport::refreshTokenModel(), Passport::authCodeModel()] as $model) {
        expect($model::query()->where('revoked', true)->pluck('id')->all())->toHaveCount(1)
            ->each->toEndWith('-' . $user->id);
    }
});

it('renews a connection while its person keeps signing in', function (): void {
    $clientId = zzRegisteredClientId();
    $user = zzSignedInPerson(self::ZZ_APP);
    $tokens = zzIssuedTokens($user, $clientId);

    $this->travel(20)->days();
    $tokens = zzRenew($tokens['refresh_token'], $clientId)->assertOk()->json();

    NoerdLogin::factory()->create(['user_id' => $user->id, 'created_at' => now()]);
    $this->travel(20)->days();
    $token = zzRenew($tokens['refresh_token'], $clientId)->assertOk()->json('access_token');

    $this->withToken($token)->zzRpc('tools/list')->assertOk();
});

it('ends a connection for good once its person has gone', function (Closure $leave): void {
    $clientId = zzRegisteredClientId();
    $user = zzSignedInPerson(self::ZZ_APP);
    $tokens = zzIssuedTokens($user, $clientId);

    $leave->call($this, $user);

    zzRenew($tokens['refresh_token'], $clientId)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
    expect(Passport::tokenModel()::query()->where('revoked', false)->exists())->toBeFalse()
        ->and(Passport::refreshTokenModel()::query()->where('revoked', false)->exists())->toBeFalse();
})->with([
    'who left the last company' => [fn(NoerdUser $user) => NoerdTenant::query()->findOrFail($user->selected_tenant_id)->removeMember($user)],
    'whose membership vanished without an event' => [fn(NoerdUser $user) => $user->tenants()->detach()],
    'whose account was deleted' => [fn(NoerdUser $user) => $user->delete()],
    'who no longer signs in' => [function (NoerdUser $user): void {
        NoerdLogin::query()->where('user_id', $user->id)->update(['created_at' => now()->subDays(31)]);
    }],
    'whom only an administrator signed in as' => [function (NoerdUser $user): void {
        NoerdLogin::query()->where('user_id', $user->id)->update(['impersonated_by_id' => NoerdUser::factory()->create()->id]);
    }],
    'whom the single sign-on has not seen' => [function (NoerdUser $user): void {
        config(['noerd.features.password_login' => false]);
        NoerdLogin::query()->where('user_id', $user->id)->update(['remember' => true]);
    }],
]);

it('keeps the connection of a person who left one of several companies, and brings none back with a new membership', function (): void {
    $clientId = zzRegisteredClientId();
    $user = zzSignedInPerson(self::ZZ_APP);
    $first = NoerdTenant::query()->findOrFail($user->selected_tenant_id);
    $second = NoerdTenant::factory()->create();
    $second->addMember($user, Profile::User->value);
    $tokens = zzIssuedTokens($user, $clientId);

    $first->removeMember($user);
    $tokens = zzRenew($tokens['refresh_token'], $clientId)->assertOk()->json();

    $second->removeMember($user);
    $second->addMember($user, Profile::User->value);
    zzRenew($tokens['refresh_token'], $clientId)->assertBadRequest();
    $this->withToken($tokens['access_token'])->zzRpc('tools/list')->assertUnauthorized();
});

it('renews no connection of a blocked account, and goes on once the reason passed', function (): void {
    $clientId = zzRegisteredClientId();
    $tokens = zzIssuedTokens(zzSignedInPerson(self::ZZ_APP), $clientId);
    $reason = 'Blocked.';
    app(SignInBlockerRegistryService::class)->register('zz.blocked', function () use (&$reason): ?string {
        return $reason;
    });

    zzRenew($tokens['refresh_token'], $clientId)->assertBadRequest();

    $reason = null;
    zzRenew($tokens['refresh_token'], $clientId)->assertOk();
});

it('sets no limit where the configuration names none', function (): void {
    config(['noerd-mcp.oauth.max_days_since_sign_in' => null]);
    $clientId = zzRegisteredClientId();
    $user = createNoerdUserForApp(self::ZZ_APP);

    zzRenew(zzIssuedTokens($user, $clientId)['refresh_token'], $clientId)->assertOk();
});

it('renews the token of a client of the host without asking about the noerd account', function (): void {
    $clientId = (string) $this->zzClient(provider: null)->id;
    $user = createNoerdUserForApp(self::ZZ_APP);
    $tokens = zzIssuedTokens($user, $clientId);
    $user->tenants()->detach();

    zzRenew($tokens['refresh_token'], $clientId)->assertOk();
});

it('asks a person whose session outlived their last sign-in to sign in again', function (): void {
    $user = zzSignedInPerson(self::ZZ_APP, ['created_at' => now()->subDays(31)]);

    $this->actingAs($user, 'noerd')
        ->get(zzAuthorizeUrl((string) $this->zzClient('Claude')->id))
        ->assertRedirect(route('noerd.login'));

    expect(Auth::guard('noerd')->check())->toBeFalse();
});

it('gives no consent to a session older than the last password change', function (): void {
    $user = zzSignedInPerson(self::ZZ_APP);
    $url = zzAuthorizeUrl((string) $this->zzClient('Claude')->id);

    $this->actingAs($user, 'noerd')->get($url)->assertOk();

    NoerdUser::query()->whereKey($user->id)->update(['password' => Hash::make('another-password')]);
    Auth::forgetGuards();
    $this->actingAs($user->fresh(), 'noerd');

    $this->get($url)->assertRedirect(route('noerd.login'));
});

it('limits only the registration of clients, not the discovery', function (): void {
    $throttle = 'throttle:' . config('noerd-mcp.oauth.throttle');

    expect(Route::getRoutes()->getByName('mcp.oauth.register')->gatherMiddleware())->toContain($throttle)
        ->and(Route::getRoutes()->getByName('mcp.oauth.authorization-server')->gatherMiddleware())->not->toContain($throttle);
});

it('counts the requests of an address whatever tokens they carry', function (): void {
    config(['noerd-mcp.endpoint.rate_limit_per_ip' => 2]);

    foreach (['a', 'b'] as $token) {
        $this->withToken($token)->postJson('/mcp')->assertUnauthorized();
    }

    $this->withToken('c')->postJson('/mcp')->assertTooManyRequests();
});

it('limits the requests of one token, not those of another', function (): void {
    config(['noerd-mcp.endpoint.rate_limit' => 1]);

    $this->withToken('a')->postJson('/mcp')->assertUnauthorized();
    $this->withToken('a')->postJson('/mcp')->assertTooManyRequests();
    $this->withToken('b')->postJson('/mcp')->assertUnauthorized();
});

it('takes the life of the tokens from the configuration', function (): void {
    [$access, $refresh] = [Passport::tokensExpireIn(), Passport::refreshTokensExpireIn()];
    config(['noerd-mcp.oauth.access_token_minutes' => 7, 'noerd-mcp.oauth.refresh_token_days' => 3]);

    try {
        (new NoerdMcpServiceProvider($this->app))->register();

        expect(CarbonInterval::instance(Passport::tokensExpireIn())->totalMinutes)->toEqual(7)
            ->and(CarbonInterval::instance(Passport::refreshTokensExpireIn())->totalDays)->toEqual(3);
    } finally {
        Passport::tokensExpireIn($access);
        Passport::refreshTokensExpireIn($refresh);
    }
});
