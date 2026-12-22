<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Noerd\Enums\Profile;
use Noerd\Helpers\NoerdAuth;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Commands\NoerdMcpInstallCommand;
use Noerd\Mcp\Helpers\McpFeature;
use Noerd\Mcp\Http\Middleware\EnsureMcpEnabled;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

beforeEach(function (): void {
    $this->zzRegisterServer();
    $this->user = createNoerdUserForApp(self::ZZ_APP, profile: Profile::Admin);
});

it('offers MCP while the config names no switch', function (): void {
    config(['noerd-mcp' => Arr::except(config('noerd-mcp'), 'enabled')]);

    expect(McpFeature::enabled())->toBeTrue();
});

it('closes the endpoint while MCP is switched off and logs nothing', function (): void {
    $this->zzActAsMcpUser($this->user->id);
    $this->zzCallTool('zz_echo', ['text' => 'hello'])->assertOk();

    config(['noerd-mcp.enabled' => false]);

    $this->zzCallTool('zz_echo', ['text' => 'hello'])->assertNotFound();

    expect(McpRequest::query()->acrossTenants()->count())->toBe(1);
});

it('closes the OAuth routes while MCP is switched off', function (): void {
    $this->get('/.well-known/oauth-authorization-server')->assertOk();

    config(['noerd-mcp.enabled' => false]);

    $this->get('/.well-known/oauth-authorization-server')->assertNotFound();
    $this->get('/.well-known/oauth-protected-resource')->assertNotFound();
    $this->postJson('/oauth/register', ['redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->assertNotFound();
    $this->actingAs($this->user, NoerdAuth::GUARD)->get('/oauth/authorize?client_id=zz')->assertNotFound();
    $this->postJson('/oauth/token', ['grant_type' => 'authorization_code'])->assertNotFound();
});

it('puts every Passport route behind the switch', function (): void {
    $passport = collect(Route::getRoutes()->getRoutes())
        ->filter(fn(RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'passport.'));

    expect($passport)->not->toBeEmpty();

    foreach ($passport as $route) {
        expect($route->gatherMiddleware())->toContain(EnsureMcpEnabled::ALIAS);
    }
});

it('closes the access log and the connectors while MCP is switched off', function (): void {
    $this->actingAs($this->user, NoerdAuth::GUARD);
    $this->get(route('noerd-mcp.requests.index'))->assertOk();
    $this->get(route('noerd-mcp.connectors'))->assertOk();

    config(['noerd-mcp.enabled' => false]);

    $this->get(route('noerd-mcp.requests.index'))->assertNotFound();
    $this->get(route('noerd-mcp.connectors'))->assertNotFound();
    $this->postJson(route('noerd-mcp.connectors.tool', ['tool' => 'disconnect']), ['client_id' => 'zz'])->assertNotFound();
});

it('hides its navigation entries while MCP is switched off', function (): void {
    File::put(appConfigsPath('setup/navigation.yml'), Yaml::dump(['blocks' => [['title' => 'Zz', 'entries' => [NoerdMcpInstallCommand::SETUP_ENTRY]]]], 6));
    File::put(appConfigsPath('profile/navigation.yml'), Yaml::dump(['blocks' => [['title' => 'Zz', 'entries' => [NoerdMcpInstallCommand::PROFILE_ENTRY]]]], 6));
    StaticConfigHelper::flushRuntimeCaches();
    $this->actingAs($this->user, NoerdAuth::GUARD);

    $titles = fn(): array => collect(StaticConfigHelper::getNavigationStructure())->pluck('entries')->flatten(1)->pluck('title')->all();

    foreach (['setup' => 'MCP Access Log', 'profile' => 'My MCP Connectors'] as $app => $title) {
        TenantHelper::setSelectedApp($app);
        config(['noerd-mcp.enabled' => true]);
        StaticConfigHelper::flushRuntimeCaches();
        expect($titles())->toContain($title);

        config(['noerd-mcp.enabled' => false]);
        StaticConfigHelper::flushRuntimeCaches();
        expect($titles())->not->toContain($title);
    }
});
