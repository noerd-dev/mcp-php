<?php

declare(strict_types=1);

namespace Noerd\Mcp\Commands;

class NoerdMcpUpdateCommand extends NoerdMcpInstallCommand
{
    protected $signature = 'noerd:update-mcp';

    protected $description = 'Update noerd/mcp-php';

    /**
     * New keys end every connection, so a missing pair (an unshared storage folder) is only reported.
     */
    protected function ensurePassportKeys(): void
    {
        if (! $this->hasPassportKeys()) {
            $this->warn('The Passport keys are missing, so no MCP client can connect. Restore storage/oauth-*.key or set PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY; a new installation runs: php artisan passport:keys');
        }
    }
}
