<?php

declare(strict_types=1);

namespace Noerd\Mcp\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;
use Noerd\Commands\Concerns\InstallsNoerdModule;
use Noerd\Mcp\Helpers\McpFeature;

class NoerdMcpInstallCommand extends Command
{
    use InstallsNoerdModule;

    public const SETUP_ENTRY = [
        'title' => 'MCP Access Log',
        'route' => 'noerd-mcp.requests.index',
        'icon' => 'clipboard-list',
        'showIfFeature' => McpFeature::NAME,
    ];

    public const PROFILE_ENTRY = [
        'title' => 'My MCP Connectors',
        'route' => 'noerd-mcp.connectors',
        'icon' => 'cpu',
        'showIfFeature' => McpFeature::NAME,
    ];

    protected $signature = 'noerd:install-mcp
                            {--migrate : Run the migrations without asking}
                            {--build : Run npm build without asking}';

    protected $description = 'Install noerd/mcp-php: the MCP endpoint behind OAuth, access log and connectors';

    protected function getModuleName(): string
    {
        return 'Noerd MCP';
    }

    protected function getAppConfigsDir(): ?string
    {
        return $this->getModuleRoot() . '/app-configs/noerd-mcp';
    }

    protected function getConfigFiles(): array
    {
        return ['noerd-mcp.php'];
    }

    protected function ensureModuleSetup(): void
    {
        $this->ensurePassportKeys();

        $this->ensureSetupNavigation('Administration', self::SETUP_ENTRY);
        $this->ensureProfileNavigation('My Account', self::PROFILE_ENTRY);
    }

    /**
     * The consent page comes with the module, so no client connects before the frontend is built.
     */
    protected function finishDeferredNpm(): void
    {
        $this->askForNpmBuild();
    }

    /**
     * Without a key pair no MCP client can connect; keys given through the environment win.
     */
    protected function ensurePassportKeys(): void
    {
        if ($this->hasPassportKeys()) {
            return;
        }

        Artisan::call('passport:keys', ['--no-interaction' => true]);
        $this->info('Passport encryption keys created.');
    }

    protected function hasPassportKeys(): bool
    {
        return config('passport.private_key') || file_exists(Passport::keyPath('oauth-private.key'));
    }
}
