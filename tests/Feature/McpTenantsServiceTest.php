<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Mcp\Models\McpUser;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Mcp\Tools\Concerns\ActsForNoerdUser;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;
use Noerd\Services\TenantContextService;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = createNoerdUserForApp('ZZMCP');
    $this->first = (int) $this->user->selected_tenant_id;
    $this->mcpTenantsService = app(McpTenantsService::class);
});

it('acts in the only membership when the selection names none', function (bool $selected): void {
    $this->user->setting->update(['selected_tenant_id' => $selected ? NoerdTenant::factory()->create()->id : null]);

    expect($this->mcpTenantsService->current($this->user))->toBe($this->first)
        ->and($this->mcpTenantsService->require($this->user))->toBe($this->first);
})->with([
    'no selection' => false,
    'a tenant the person is no member of' => true,
]);

it('asks for a choice while the selection names no membership and there are several', function (): void {
    NoerdTenant::factory()->create()->addMember($this->user, 'USER');
    $this->user->setting->update(['selected_tenant_id' => NoerdTenant::factory()->create()->id]);

    expect($this->mcpTenantsService->current($this->user))->toBeNull()
        ->and(fn() => $this->mcpTenantsService->require($this->user))->toThrow(InvalidArgumentException::class, 'switch_tenant');
});

it('refuses to switch to a tenant that is no id', function (mixed $requested): void {
    expect(fn() => $this->mcpTenantsService->switchTo($this->user, $requested))->toThrow(InvalidArgumentException::class)
        ->and($this->mcpTenantsService->current($this->user->fresh()))->toBe($this->first);
})->with([
    'a text' => 'abc',
    'zero' => 0,
    'a negative number' => -1,
    'nothing' => null,
]);

it('refuses to switch to a tenant the person is no member of', function (): void {
    $foreign = NoerdTenant::factory()->create();

    expect(fn() => $this->mcpTenantsService->switchTo($this->user, $foreign->id))->toThrow(InvalidArgumentException::class)
        ->and($this->mcpTenantsService->current($this->user->fresh()))->toBe($this->first);
});

it('runs a call in its tenant, restores the context and files the request under it', function (): void {
    $request = Request::create('/mcp', 'POST');
    app()->instance('request', $request);

    $ranIn = $this->mcpTenantsService->run($this->first, fn(): ?int => TenantContextService::current());

    expect($ranIn)->toBe($this->first)
        ->and(TenantContextService::current())->toBeNull()
        ->and($this->mcpTenantsService->loggedTenant($request))->toBe($this->first);
});

it('files a request whose calls ran in several tenants under no tenant', function (): void {
    $request = Request::create('/mcp', 'POST');
    $request->attributes->set(McpTenantsService::RAN_ATTRIBUTE, [$this->first => true, $this->first + 1 => true]);

    expect($this->mcpTenantsService->loggedTenant($request))->toBeNull();
});

it('files a request without calls under the tenant the person acts in', function (): void {
    $request = Request::create('/mcp', 'POST');

    expect($this->mcpTenantsService->loggedTenant($request))->toBeNull();

    $request->attributes->set(ActAsNoerdUser::TENANT_ATTRIBUTE, $this->first);

    expect($this->mcpTenantsService->loggedTenant($request))->toBe($this->first);
});

it('keeps every call of a request in its tenant when the selection changes meanwhile', function (): void {
    $second = NoerdTenant::factory()->create();
    $second->addMember($this->user, 'USER');
    $request = Request::create('/mcp', 'POST');
    app()->instance('request', $request);
    $request->setUserResolver(fn(): McpUser => McpUser::query()->findOrFail($this->user->id));

    $response = app(ActAsNoerdUser::class)->handle($request, function () use ($second): Response {
        $this->user->setting->update(['selected_tenant_id' => $second->id]);

        return new Response((string) $this->mcpTenantsService->require($this->user));
    });

    expect($response->getContent())->toBe((string) $this->first);

    $next = Request::create('/mcp', 'POST');
    app()->instance('request', $next);

    expect($this->mcpTenantsService->pin($next, $this->user->fresh()))->toBe($second->id);
});

it('lets a tool of a module act only in a tenant and with the permission on every model it names', function (): void {
    $tool = new class {
        use ActsForNoerdUser;

        /**
         * @return array{read: bool, create: bool, write: bool, link: string|null}
         */
        public function may(): array
        {
            return [
                'read' => $this->mayRead(NoerdTenant::class, NoerdUser::class),
                'create' => $this->mayCreate(NoerdTenant::class),
                'write' => $this->mayWrite(NoerdTenant::class),
                'link' => $this->link('zz.nowhere'),
            ];
        }
    };

    expect($tool->may())->toBe(['read' => false, 'create' => false, 'write' => false, 'link' => null]);

    actingAsNoerdUserForApp('ZZMCPMAY');
    expect($tool->may())->toBe(['read' => true, 'create' => true, 'write' => true, 'link' => null]);

    allowOnlyReading();
    expect($tool->may())->toBe(['read' => true, 'create' => false, 'write' => false, 'link' => null]);
});
