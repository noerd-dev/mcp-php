<?php

declare(strict_types=1);

namespace Noerd\Mcp\Providers;

use Carbon\CarbonInterval;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\Scope;
use Noerd\Enums\OutsideChannels;
use Noerd\Events\TenantMemberRemoved;
use Noerd\Http\Middleware\HandleInertiaRequests;
use Noerd\Mcp\Commands\NoerdMcpInstallCommand;
use Noerd\Mcp\Commands\NoerdMcpUpdateCommand;
use Noerd\Mcp\Commands\PruneMcpRequestsCommand;
use Noerd\Mcp\Contracts\McpAccess;
use Noerd\Mcp\Helpers\McpFeature;
use Noerd\Mcp\Helpers\McpRoutes;
use Noerd\Mcp\Http\Middleware\EnsureMcpEnabled;
use Noerd\Mcp\Http\Middleware\LoadConsentAsPage;
use Noerd\Mcp\Http\Middleware\PrepareMcpConsent;
use Noerd\Mcp\Lint\DuplicateToolNamesLinter;
use Noerd\Mcp\Models\McpUser;
use Noerd\Mcp\Services\FullMcpAccessService;
use Noerd\Mcp\Services\McpChannelCallsService;
use Noerd\Mcp\Services\McpConnectorsService;
use Noerd\Mcp\Services\McpRefreshTokenRepositoryService;
use Noerd\Mcp\Services\McpServerRegistryService;
use Noerd\Middleware\NoerdAuthenticateSession;
use Noerd\Middleware\RefuseImpersonation;
use Noerd\Models\NoerdUser;
use Noerd\Providers\NoerdModuleServiceProvider;
use Noerd\Services\ChannelCatalogService;
use Noerd\Services\LinterRegistryService;

/**
 * Serves the MCP endpoint `/mcp` behind Passport OAuth for noerd users; `noerd-mcp.enabled` switches all of it off.
 */
class NoerdMcpServiceProvider extends NoerdModuleServiceProvider
{
    public const string GUARD = 'noerd-mcp';

    public const string USER_PROVIDER = 'noerd_mcp_users';

    /**
     * Passport routes that hand out lasting access: closed during an impersonation.
     */
    public const array CONSENT_ROUTES = [
        'passport.authorizations.authorize',
        'passport.authorizations.approve',
        'passport.authorizations.deny',
        'passport.token.refresh',
    ];

    public const string SCOPE = 'mcp:use';

    public const string RATE_LIMITER = 'noerd-mcp';

    protected string $moduleKey = 'noerd-mcp';

    protected array $commands = [
        NoerdMcpInstallCommand::class,
        NoerdMcpUpdateCommand::class,
        PruneMcpRequestsCommand::class,
    ];

    protected array $configs = ['noerd-mcp'];

    protected function registerModule(): void
    {
        $this->app->singleton(McpServerRegistryService::class);
        $this->app->singletonIf(McpAccess::class, FullMcpAccessService::class);
        $this->app->bind(RefreshTokenRepository::class, McpRefreshTokenRepositoryService::class);

        // Set at runtime so the host's config/auth.php stays untouched.
        config([
            'auth.guards.' . self::GUARD => config('auth.guards.' . self::GUARD) ?? [
                'driver' => 'passport',
                'provider' => self::USER_PROVIDER,
            ],
            'auth.providers.' . self::USER_PROVIDER => config('auth.providers.' . self::USER_PROVIDER) ?? [
                'driver' => 'eloquent',
                'model' => McpUser::class,
            ],
        ]);

        // Passport merges its default `web` guard into the config, so only a host that published config/passport.php keeps its own.
        if (config('passport.guard') === null || ! file_exists($this->app->configPath('passport.php'))) {
            config(['passport.guard' => 'noerd']);
        }

        $this->configureOAuth();
    }

    protected function features(): array
    {
        return [McpFeature::NAME => McpFeature::enabled(...)];
    }

    protected function bootModule(): void
    {
        $this->app['router']->aliasMiddleware(EnsureMcpEnabled::ALIAS, EnsureMcpEnabled::class);

        $this->app->make(McpChannelCallsService::class)->register($this->app->make(ChannelCatalogService::class));
        $this->app->make(LinterRegistryService::class)->register(DuplicateToolNamesLinter::class);

        Passport::authorizationView(self::consentPage(...));

        // Scoped to Passport's routes: the host's own guest redirect stays untouched.
        $this->app->make(ExceptionHandler::class)->renderable(
            function (AuthenticationException $exception, Request $request) {
                if (! $request->expectsJson() && $request->routeIs('passport.*') && Route::has('noerd.login')) {
                    return redirect()->guest(route('noerd.login'));
                }

                return null;
            },
        );

        RateLimiter::for(self::RATE_LIMITER, fn(Request $request): array => [
            Limit::perMinute(max(1, (int) config('noerd-mcp.endpoint.rate_limit', 300)))
                ->by('token:' . hash('sha256', $request->bearerToken() ?? (string) $request->ip())),
            Limit::perMinute(max(1, (int) config('noerd-mcp.endpoint.rate_limit_per_ip', 3000)))
                ->by('ip:' . $request->ip()),
        ]);

        NoerdUser::updated(function (NoerdUser $user): void {
            if ($user->wasChanged('password')) {
                $this->app->make(McpConnectorsService::class)->disconnectAll($user->id);
            }
        });

        NoerdUser::deleted(fn(NoerdUser $user) => $this->app->make(McpConnectorsService::class)->disconnectAll((int) $user->id));

        // Without this a connection would come back to life once the person is added again.
        Event::listen(TenantMemberRemoved::class, function (TenantMemberRemoved $event): void {
            if (DB::table('noerd_tenant_user')->where('user_id', $event->userId)->doesntExist()) {
                $this->app->make(McpConnectorsService::class)->disconnectAll($event->userId);
            }
        });

        $this->app->booted(function (): void {
            $this->bindRegisteredClients();

            if ($this->app->routesAreCached()) {
                return;
            }

            $this->protectConsent();
            Route::getRoutes()->getByName(self::CONSENT_ROUTES[0])?->middleware([PrepareMcpConsent::class, LoadConsentAsPage::class, HandleInertiaRequests::class]);
            $this->closePassportWhileOff();
            $this->registerMcpRoutes();
        });
    }

    /**
     * @param  array{client: Client, user: McpUser|NoerdUser, scopes: list<Scope>, request: Request, authToken: string}  $parameters
     */
    private static function consentPage(array $parameters): Response
    {
        ['client' => $client, 'user' => $user, 'scopes' => $scopes, 'request' => $request, 'authToken' => $authToken] = $parameters;

        return Inertia::render('noerd-mcp/Authorize', [
            'title' => __('Authorize :name', ['name' => $client->name]),
            'account' => $user->loginName(),
            'redirectUri' => $request->query('redirect_uri') ?? $client->redirect_uris[0] ?? null,
            'scopes' => array_map(fn(Scope $scope): string => __($scope->description), $scopes),
            'fields' => [
                '_token' => csrf_token(),
                'state' => (string) $request->query('state'),
                'client_id' => (string) $client->getKey(),
                'auth_token' => $authToken,
            ],
            'urls' => [
                'approve' => route('passport.authorizations.approve', absolute: false),
                'deny' => route('passport.authorizations.deny', absolute: false),
            ],
        ]);
    }

    /**
     * The device flow Passport enables by default would be a second way to a token and stays off.
     */
    private function configureOAuth(): void
    {
        Passport::$deviceCodeGrantEnabled = false;

        Passport::tokensExpireIn(CarbonInterval::minutes(max(1, (int) config('noerd-mcp.oauth.access_token_minutes', 60))));
        Passport::refreshTokensExpireIn(CarbonInterval::days(max(1, (int) config('noerd-mcp.oauth.refresh_token_days', 30))));

        // The file laravel/mcp publishes allows every domain; whoever wants that says so in noerd-mcp.
        if (! file_exists($this->app->configPath('mcp.php')) || in_array('*', (array) config('mcp.redirect_domains'), true)) {
            config(['mcp.redirect_domains' => config('noerd-mcp.oauth.redirect_domains', [])]);
        }
    }

    /**
     * The consent is no noerd page, so a session from before a password change has to end here as well.
     */
    private function protectConsent(): void
    {
        foreach (self::CONSENT_ROUTES as $name) {
            Route::getRoutes()->getByName($name)?->middleware([NoerdAuthenticateSession::class, RefuseImpersonation::ALIAS])->outsideChannels(OutsideChannels::Account);
        }
    }

    /**
     * The mark of an MCP client: only its tokens open the endpoint, and none of them another Passport guard of the host.
     */
    private function bindRegisteredClients(): void
    {
        Passport::clientModel()::creating(function (Client $client): void {
            if (request()->routeIs('mcp.oauth.register')) {
                $client->setAttribute('provider', self::USER_PROVIDER);
            }
        });
    }

    private function closePassportWhileOff(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'passport.')) {
                $route->middleware(EnsureMcpEnabled::ALIAS);
            }
        }
    }

    private function registerMcpRoutes(): void
    {
        Route::middleware(EnsureMcpEnabled::ALIAS)->group(fn() => Mcp::oauthRoutes());
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->getByName('mcp.oauth.register')?->middleware('throttle:' . config('noerd-mcp.oauth.throttle', '10,1'));

        McpRoutes::endpoint();
    }
}
