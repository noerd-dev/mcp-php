<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Providers\NoerdMcpServiceProvider;
use Noerd\Models\NoerdLogin;
use Noerd\Models\NoerdUser;

/**
 * The OAuth clients a person connected; disconnecting revokes every token of that client, refresh tokens included.
 */
class McpConnectorsService
{
    /**
     * @return list<array{client_id: string, name: string, last_used_at: ?CarbonInterface}>
     */
    public function forUser(int $userId): array
    {
        $refreshTokens = (new (Passport::refreshTokenModel())())->getTable();
        $refreshUntil = fn($query) => $query->from($refreshTokens)
            ->whereColumn("{$refreshTokens}.access_token_id", (new (Passport::tokenModel())())->getTable() . '.id')
            ->where("{$refreshTokens}.revoked", false)
            ->where(fn($expiry) => $expiry->whereNull("{$refreshTokens}.expires_at")->orWhere("{$refreshTokens}.expires_at", '>', now()));

        // A client stays connected while its refresh token lives, long after its access token ran out.
        $tokens = Passport::tokenModel()::query()
            ->where('user_id', $userId)
            ->whereIn('client_id', $this->mcpClients())
            ->where('revoked', false)
            ->where(fn($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now())->orWhereExists($refreshUntil))
            ->with('client')
            ->get()
            ->groupBy('client_id');

        $lastUsed = McpRequest::query()
            ->acrossTenants()
            ->where('user_id', $userId)
            ->whereIn('client_id', $tokens->keys()->all())
            ->groupBy('client_id')
            ->pluck(DB::raw('MAX(created_at)'), 'client_id');

        return $tokens->map(function ($clientTokens, $clientId) use ($lastUsed): array {
            $client = $clientTokens->first()->client;
            $lastUsedAt = $lastUsed[$clientId] ?? null;

            return [
                'client_id' => (string) $clientId,
                'name' => $client?->name ?? __('Unknown client'),
                'last_used_at' => $lastUsedAt === null ? null : now()->parse($lastUsedAt),
            ];
        })->sortBy('name')->values()->all();
    }

    public function disconnect(int $userId, string $clientId): void
    {
        $this->revoke($userId, $clientId);
    }

    /**
     * Ends every connection of the person, codes not exchanged yet included.
     */
    public function disconnectAll(int $userId): void
    {
        $this->revoke($userId);
    }

    /**
     * Whether a connection may go on; one whose person left or stopped signing in is ended for good.
     *
     * A sign-in blocker only refuses, since its reason may pass.
     */
    public function mayRenew(int $userId, string $clientId): bool
    {
        if (! $this->mcpClients()->whereKey($clientId)->exists()) {
            return true;
        }

        $user = NoerdUser::query()->find($userId);

        if ($user === null || ! $user->tenants()->exists() || $this->signInExpired($user)) {
            $this->disconnect($userId, $clientId);

            return false;
        }

        return $user->signInRefusal() === null;
    }

    /**
     * Whether the person last signed in longer ago than a connection may go on without it.
     */
    public function signInExpired(NoerdUser $user): bool
    {
        $days = config('noerd-mcp.oauth.max_days_since_sign_in', 30);

        if ($days === null) {
            return false;
        }

        return NoerdLogin::query()
            ->withoutImpersonations()
            ->where('user_id', $user->getKey())
            // Without the password login a remembered sign-in is one the provider was never asked about.
            ->when(! NoerdAuth::passwordLoginEnabled(), fn(Builder $query) => $query->where('remember', false))
            ->where('created_at', '>', now()->subDays(max(1, (int) $days)))
            ->doesntExist();
    }

    /**
     * A client of the host's own OAuth names users of the host, whose ids may equal those of noerd accounts.
     *
     * @return Builder<Client>
     */
    private function mcpClients(): Builder
    {
        return Passport::client()->newQuery()->where('provider', NoerdMcpServiceProvider::USER_PROVIDER)->select('id');
    }

    private function revoke(int $userId, ?string $clientId = null): void
    {
        DB::transaction(function () use ($userId, $clientId): void {
            $tokenIds = Passport::tokenModel()::query()
                ->where('user_id', $userId)
                ->whereIn('client_id', $this->mcpClients())
                ->when($clientId !== null, fn($query) => $query->where('client_id', $clientId))
                ->pluck('id');

            Passport::tokenModel()::query()->whereIn('id', $tokenIds)->update(['revoked' => true]);
            Passport::refreshTokenModel()::query()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
            Passport::authCodeModel()::query()
                ->where('user_id', $userId)
                ->whereIn('client_id', $this->mcpClients())
                ->when($clientId !== null, fn($query) => $query->where('client_id', $clientId))
                ->update(['revoked' => true]);
        });
    }
}
