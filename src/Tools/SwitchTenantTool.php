<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Mcp\Tools\Concerns\ActsForNoerdUser;

class SwitchTenantTool extends Tool
{
    use ActsForNoerdUser;

    protected string $name = 'switch_tenant';

    protected string $description = 'Switches to another company you work for (an id from list_tenants): every following tool acts in it, '
        . 'and the application shows it too. Only when the user asks for another company; search the tools again afterwards.';

    public function handle(Request $request): Response
    {
        $user = NoerdAuth::user();

        if ($user === null) {
            return $this->forbidden();
        }

        try {
            $tenant = app(McpTenantsService::class)->switchTo($user, $request->get('tenant_id'));
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        }

        return $this->answer([
            'company' => ['id' => (int) $tenant->id, 'name' => $tenant->name],
            'message' => __('You now work in :company.', ['company' => $tenant->name]),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tenant_id' => $schema->integer()->description('The company to work in (an id from list_tenants).')->required(),
        ];
    }
}
