<?php

declare(strict_types=1);

namespace Noerd\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Passport\ClientRepository;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Mcp\Services\McpConnectorsService;
use Symfony\Component\HttpFoundation\Response;

/**
 * An MCP client is always allowed by the noerd user signed in, whatever guard the host's Passport runs on.
 */
final class PrepareMcpConsent
{
    public function __construct(
        private readonly ClientRepository $clients,
        private readonly McpConnectorsService $mcpConnectorsService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $clientId = $request->query('client_id');
        $client = is_string($clientId) && $clientId !== '' ? $this->clients->findActive($clientId) : null;

        if ($client?->provider === NoerdMcpServiceProvider::USER_PROVIDER) {
            config(['passport.guard' => NoerdAuth::GUARD]);

            // A client that names no scope gets the one the endpoint asks for.
            if (blank($request->query('scope'))) {
                $request->query->set('scope', NoerdMcpServiceProvider::SCOPE);
            }

            $user = NoerdAuth::user();

            // A session left open must not start a connection that could never be renewed.
            if ($user !== null && $this->mcpConnectorsService->signInExpired($user)) {
                $request->query->set('prompt', 'login');
            }
        }

        return $next($request);
    }
}
