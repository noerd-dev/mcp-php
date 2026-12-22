<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Noerd\Mcp\Tools\Concerns\ActsForNoerdUser;
use Noerd\Services\TenantContextService;

/**
 * Answers the tenant it runs in, the tenant of its context and the text it got.
 */
class ZzEchoTool extends Tool
{
    use ActsForNoerdUser;

    protected string $name = 'zz_echo';

    protected string $description = 'Echoes the text and the tenant.';

    public function handle(Request $request): Response
    {
        return $this->answer(['tenant_id' => $this->tenantId(), 'context_tenant_id' => TenantContextService::current(), 'text' => (string) $request->get('text')]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['text' => $schema->string()];
    }
}
