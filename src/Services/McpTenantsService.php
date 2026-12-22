<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Noerd\Helpers\TenantHelper;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Services\RequestStateService;
use Noerd\Services\TenantContextService;

/**
 * The tenant an MCP call acts in; MCP reaches memberships only, also for a super admin.
 */
class McpTenantsService
{
    public const string RAN_ATTRIBUTE = 'noerd-mcp.ran_tenant_ids';

    private const string PINNED_ATTRIBUTE = 'noerd-mcp.pinned_tenant';

    /**
     * @return Collection<int, NoerdTenant>
     */
    public function memberships(NoerdUser $user): Collection
    {
        return $user->tenants()->orderBy('name')->get();
    }

    public function hasAny(NoerdUser $user): bool
    {
        return RequestStateService::remember("noerd-mcp.has-tenants.{$user->getKey()}", fn(): bool => $user->tenants()->exists());
    }

    public function isMember(NoerdUser $user, int $tenantId): bool
    {
        return $tenantId > 0 && $user->canAccessTenant($tenantId);
    }

    /**
     * Null while there is a choice to make.
     */
    public function current(NoerdUser $user): ?int
    {
        $pinned = request()->attributes->get(self::PINNED_ATTRIBUTE);

        if (is_array($pinned) && $pinned['user'] === (int) $user->getKey()) {
            return $pinned['tenant'];
        }

        $selected = (int) $user->userSetting()->value('selected_tenant_id');

        if ($this->isMember($user, $selected)) {
            return $selected;
        }

        $memberships = $user->tenants()->limit(2)->pluck('noerd_tenants.id');

        return $memberships->count() === 1 ? (int) $memberships->first() : null;
    }

    /**
     * Fix the tenant for the whole request: its tools were chosen for this one, and a selection changed on a screen meanwhile must not move its calls.
     */
    public function pin(Request $request, NoerdUser $user): ?int
    {
        $request->attributes->remove(self::PINNED_ATTRIBUTE);
        $tenantId = $this->current($user);
        $request->attributes->set(self::PINNED_ATTRIBUTE, ['user' => (int) $user->getKey(), 'tenant' => $tenantId]);

        return $tenantId;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function require(NoerdUser $user): int
    {
        return $this->current($user)
            ?? throw new InvalidArgumentException(__('Choose the company first with switch_tenant — list_tenants lists yours.'));
    }

    /**
     * Changes the selection for every screen too; the next request acts in it.
     *
     * @throws InvalidArgumentException
     */
    public function switchTo(NoerdUser $user, mixed $requested): NoerdTenant
    {
        $tenantId = filter_var($requested, FILTER_VALIDATE_INT);

        if ($tenantId === false || ! $this->isMember($user, $tenantId)) {
            throw new InvalidArgumentException(__('You are not a member of this company — list_tenants lists yours.'));
        }

        $user->selected_tenant_id = $tenantId;
        TenantHelper::clearCache();

        return NoerdTenant::query()->findOrFail($tenantId);
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function run(int $tenantId, Closure $work): mixed
    {
        $this->remember($tenantId);

        return TenantContextService::run($tenantId, $work);
    }

    /**
     * Null when the calls ran in several tenants, so no tenant's admins read another tenant's data in their log.
     */
    public function loggedTenant(Request $request): ?int
    {
        $ran = $request->attributes->get(self::RAN_ATTRIBUTE);

        if (is_array($ran) && $ran !== []) {
            return count($ran) === 1 ? (int) array_key_first($ran) : null;
        }

        $default = $request->attributes->get(ActAsNoerdUser::TENANT_ATTRIBUTE);

        return $default === null ? null : (int) $default;
    }

    private function remember(int $tenantId): void
    {
        $attributes = request()->attributes;
        $ran = $attributes->get(self::RAN_ATTRIBUTE);
        $ran = is_array($ran) ? $ran : [];
        $ran[$tenantId] = true;
        $attributes->set(self::RAN_ATTRIBUTE, $ran);
    }
}
