<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Illuminate\Contracts\Events\Dispatcher;
use Laravel\Passport\Bridge\RefreshTokenRepository;
use Laravel\Passport\Passport;

/**
 * Passport renews a token without looking at the person; an MCP connection is asked about them first.
 */
class McpRefreshTokenRepositoryService extends RefreshTokenRepository
{
    public function __construct(Dispatcher $events, private readonly McpConnectorsService $mcpConnectorsService)
    {
        parent::__construct($events);
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        if (parent::isRefreshTokenRevoked($tokenId)) {
            return true;
        }

        $token = Passport::tokenModel()::query()
            ->whereKey(Passport::refreshTokenModel()::query()->whereKey($tokenId)->value('access_token_id'))
            ->first();

        return $token !== null && ! $this->mcpConnectorsService->mayRenew((int) $token->user_id, (string) $token->client_id);
    }
}
