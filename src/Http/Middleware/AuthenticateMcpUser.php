<?php

declare(strict_types=1);

namespace Noerd\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Noerd\Mcp\Models\McpUser;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/**
 * Without a valid token of the scope `mcp:use` it answers 401 as JSON, never a redirect, so the client starts the OAuth flow.
 */
class AuthenticateMcpUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard(NoerdMcpServiceProvider::GUARD);

        $user = $guard->user();

        if (! $user instanceof McpUser || ! $user->tokenCan(NoerdMcpServiceProvider::SCOPE) || ! $this->isFromMcpClient($user)) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $request->setUserResolver(fn() => $user);

        return $next($request);
    }

    /**
     * Passport lets a client without a provider pass every guard, so a token of the host's own user would act as the noerd user of the same id.
     */
    private function isFromMcpClient(McpUser $user): bool
    {
        $token = $user->token();

        return $token instanceof AccessToken
            && Passport::client()->newQuery()->whereKey($token->oauth_client_id)->value('provider') === NoerdMcpServiceProvider::USER_PROVIDER;
    }
}
