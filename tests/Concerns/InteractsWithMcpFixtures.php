<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Mcp\Helpers\McpRoutes;
use Noerd\Mcp\Models\McpUser;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Mcp\Services\McpServerRegistryService;
use Noerd\Mcp\Tests\Fixtures\ZzEchoServer;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNoteResource;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRegistry;
use Symfony\Component\Yaml\Yaml;

/**
 * The made-up module server and notes on the MCP endpoint, a connected OAuth client and its JSON-RPC calls.
 */
trait InteractsWithMcpFixtures
{
    protected const string ZZ_APP = 'ZZMCP';

    protected const string ZZ_SERVER = 'zz-echo';

    /** @var array{0: string, 1: string}|null */
    private static ?array $zzPassportKeys = null;

    protected function zzRegisterServer(): void
    {
        $this->zzPassportKeys();

        app(McpServerRegistryService::class)->register(self::ZZ_SERVER, ZzEchoServer::class, self::ZZ_APP, 'Zz Echo', 'Echoes for tests.');

        if (! app('router')->has(McpRoutes::NAME)) {
            McpRoutes::endpoint();
            app('router')->getRoutes()->refreshNameLookups();
        }
    }

    /**
     * Passport builds its token guard with the public key, so even a request without a token needs a key pair.
     */
    protected function zzPassportKeys(): void
    {
        if (self::$zzPassportKeys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            self::$zzPassportKeys = [$private, openssl_pkey_get_details($key)['key']];
        }

        config(['passport.private_key' => self::$zzPassportKeys[0], 'passport.public_key' => self::$zzPassportKeys[1]]);
    }

    /**
     * The table of the made-up notes and their resource `zz_mcp_note`, without its screens.
     */
    protected function zzNotes(): void
    {
        // Plain DDL would end the test's transaction in MySQL, so the table is a temporary one.
        Schema::create('zz_mcp_notes', function (Blueprint $table): void {
            $table->temporary();
            $table->id();
            $table->foreignId('tenant_id');
            $table->string('title');
            $table->timestamps();
        });

        $this->zzRegisterNotes();
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields  what differs per field
     * @param  array<string, mixed>  $contract  what differs next to the fields
     */
    protected function zzRegisterNotes(array $fields = [], array $contract = []): void
    {
        app(ResourceRegistry::class)->register(ZzMcpNoteResource::class, 'zz_mcp_note', [
            'plural' => 'zz_mcp_notes',
            'label' => 'note',
            'channels' => [ResourceContext::API, ResourceContext::MCP],
            ...$contract,
            'fields' => array_replace_recursive([
                'title' => ['type' => 'string', 'required' => true, 'max' => 50],
                'created_at' => ['type' => 'datetime', 'readOnly' => true],
            ], $fields),
        ]);
    }

    /**
     * Writes the form (`zzmcp::zz-{entity}-detail`) and the list (`zzmcp::zz-{entity}s-list`) of a made-up resource.
     *
     * @param  array<string, string>  $fields  field => type
     * @param  list<string>  $actions
     */
    protected function zzScreens(string $entity, array $fields, array $actions = []): void
    {
        $root = appConfigsPath('zzmcp');
        File::ensureDirectoryExists("{$root}/details");
        File::ensureDirectoryExists("{$root}/lists");

        File::put("{$root}/details/zz-{$entity}-detail.yml", Yaml::dump([
            'title' => 'Zz',
            'access' => 'members',
            'channels' => ['screen', 'api', 'mcp', 'agent'],
            'fields' => array_map(fn(string $name, string $type): array => ['field' => $name, 'type' => $type], array_keys($fields), $fields),
            'actions' => array_map(fn(string $action): array => ['label' => $action, 'action' => $action], $actions),
        ], 4));
        File::put("{$root}/lists/zz-{$entity}s-list.yml", Yaml::dump([
            'title' => 'Zz',
            'access' => 'members',
            'channels' => ['screen', 'api', 'mcp', 'agent'],
            'columns' => array_map(fn(string $name): array => ['field' => $name], array_keys($fields)),
        ], 4));

        StaticConfigHelper::flushRuntimeCaches();
        $this->beforeApplicationDestroyed(function () use ($root): void {
            File::deleteDirectory($root);
            StaticConfigHelper::flushRuntimeCaches();
        });
    }

    /**
     * Replaces who may use the list and the form of a made-up entity.
     *
     * @param  array{apps?: list<string>, access?: string}  $access
     */
    protected function zzScreenAccess(string $entity, array $access): void
    {
        foreach (["details/zz-{$entity}-detail.yml", "lists/zz-{$entity}s-list.yml"] as $file) {
            $path = appConfigsPath("zzmcp/{$file}");
            $config = Yaml::parseFile($path);
            unset($config['apps'], $config['access']);
            File::put($path, Yaml::dump([...$config, ...$access], 4));
        }

        StaticConfigHelper::flushRuntimeCaches();
    }

    /**
     * The MCP calls `noerd:channels` lists, by group and row.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, array<string, string|null>>
     */
    protected function zzMcpCalls(array $options = []): array
    {
        expect(Artisan::call('noerd:channels', ['--channel' => ['mcp'], '--json' => true, ...$options]))->toBe(0);

        return collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))
            ->mapWithKeys(fn(array $group): array => [$group['group'] => array_column($group['rows'], 'mcp', 'name')])
            ->all();
    }

    protected function zzClient(string $name = 'Claude', ?string $provider = NoerdMcpServiceProvider::USER_PROVIDER): Client
    {
        return Passport::clientModel()::query()->forceCreate([
            'name' => $name,
            'provider' => $provider,
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'revoked' => false,
        ]);
    }

    /**
     * Signs the person in with an access token of the client, on the MCP guard.
     */
    protected function zzActAsMcpUser(int $userId, ?Client $client = null): McpUser
    {
        $this->zzPassportKeys();
        $user = McpUser::query()->findOrFail($userId);

        return Passport::actingAs($user, ['mcp:use'], NoerdMcpServiceProvider::GUARD, $client ?? $this->zzClient());
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function zzCallTool(string $tool, array $arguments = []): TestResponse
    {
        return $this->zzRpc('tools/call', ['name' => $tool, 'arguments' => $arguments]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function zzRpc(string $method, array $params = []): TestResponse
    {
        return $this->postJson('/' . McpRoutes::PATH, [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => $params,
        ], ['Accept' => 'application/json, text/event-stream']);
    }
}
