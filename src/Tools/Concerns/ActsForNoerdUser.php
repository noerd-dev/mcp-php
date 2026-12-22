<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools\Concerns;

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Response;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\NoerdAuth;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Mcp\Services\McpTenantsService;

/**
 * What every module tool shares: the tenant of the acting user (set by {@see ActAsNoerdUser}), permissions and answers.
 */
trait ActsForNoerdUser
{
    protected function tenantId(): ?int
    {
        $user = NoerdAuth::user();

        return $user === null ? null : app(McpTenantsService::class)->current($user);
    }

    protected function forbidden(): Response
    {
        return Response::error(__('This action is unauthorized.'));
    }

    /**
     * @param  class-string  ...$modelClasses
     */
    protected function mayRead(string ...$modelClasses): bool
    {
        return $this->allows(AccessHelper::canReadObject(...), $modelClasses);
    }

    /**
     * @param  class-string  ...$modelClasses
     */
    protected function mayCreate(string ...$modelClasses): bool
    {
        return $this->allows(AccessHelper::canCreateObject(...), $modelClasses);
    }

    /**
     * @param  class-string  ...$modelClasses
     */
    protected function mayWrite(string ...$modelClasses): bool
    {
        return $this->allows(AccessHelper::canWriteObject(...), $modelClasses);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function answer(array $data): Response
    {
        return Response::json($data);
    }

    /**
     * Null where the route does not exist in this installation.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function link(string $name, array $parameters = []): ?string
    {
        return Route::has($name) ? route($name, $parameters) : null;
    }

    /**
     * @param  list<class-string>  $modelClasses
     */
    private function allows(callable $check, array $modelClasses): bool
    {
        foreach ($modelClasses as $modelClass) {
            if (! $check($modelClass)) {
                return false;
            }
        }

        return $this->tenantId() !== null;
    }
}
