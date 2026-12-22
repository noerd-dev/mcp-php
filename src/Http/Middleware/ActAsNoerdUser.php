<?php

declare(strict_types=1);

namespace Noerd\Mcp\Http\Middleware;

use Illuminate\Http\Request;
use Noerd\Data\ActingUser;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Middleware\ActsAsUser;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs an MCP request as the noerd user behind the token, in their tenant ({@see McpTenantsService}) and language; goes after {@see AuthenticateMcpUser}.
 */
class ActAsNoerdUser extends ActsAsUser
{
    public const string TENANT_ATTRIBUTE = 'noerd-mcp.tenant_id';

    public const string USER_ATTRIBUTE = 'noerd-mcp.user_id';

    protected function resolve(Request $request): ActingUser|Response
    {
        // An account that never signs in (an agent's) gets no token's access either.
        $user = self::signedInUser($request->user());

        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->attributes->set(self::USER_ATTRIBUTE, $user->id);

        $mcpTenantsService = app(McpTenantsService::class);

        if (! $mcpTenantsService->hasAny($user)) {
            return response()->json(['message' => __('You are not a member of any company.')], 403);
        }

        $tenantId = $mcpTenantsService->pin($request, $user);

        if ($tenantId !== null) {
            $request->attributes->set(self::TENANT_ATTRIBUTE, $tenantId);
        }

        return new ActingUser($user, tenantId: $tenantId, locale: $user->locale);
    }
}
