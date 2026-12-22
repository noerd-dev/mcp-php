<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Server\Tool;
use Noerd\Enums\Profile;
use Noerd\Mcp\Contracts\McpAccess;
use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdTenant;
use Noerd\Models\NoerdUser;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

/**
 * An access rule that counts its questions and refuses the people it names.
 *
 * @param  list<int>  $refused
 */
function zzCountingMcpAccess(array $refused = []): object
{
    $access = new class ($refused) implements McpAccess {
        public int $asked = 0;

        /**
         * @param  list<int>  $refused
         */
        public function __construct(private readonly array $refused) {}

        public function levelFor(NoerdUser $user, int $tenantId): McpAccessLevel
        {
            $this->asked++;

            return in_array((int) $user->getKey(), $this->refused, true) ? McpAccessLevel::None : McpAccessLevel::Write;
        }
    };

    app()->instance(McpAccess::class, $access);

    return $access;
}

beforeEach(function (): void {
    config(['noerd.tenants.enabled' => true]);
    $this->zzRegisterServer();
    $this->user = createNoerdUserForApp(self::ZZ_APP);
    $this->actingAs($this->user, 'noerd');
});

it('asks the access level once for the whole catalog', function (): void {
    $access = zzCountingMcpAccess();

    $toolset = app(McpToolsService::class)->forUser();

    expect(array_map(fn(Tool $tool): string => $tool->name(), $toolset->tools))->toContain('zz_echo', 'zz_fail')
        ->and($access->asked)->toBe(1);
});

it('reads the memberships of the person no more than once while the catalog is built', function (): void {
    $membershipQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$membershipQueries): void {
        if (str_contains($query->sql, 'noerd_tenant_user')) {
            $membershipQueries[] = $query->sql . json_encode($query->bindings);
        }
    });

    app(McpToolsService::class)->forUser();

    expect($membershipQueries)->not->toBe([])
        ->and($membershipQueries)->toBe(array_values(array_unique($membershipQueries)));
});

it('builds the catalog of the next person anew', function (): void {
    $other = NoerdUser::factory()->create(['selected_tenant_id' => $this->user->selected_tenant_id]);
    NoerdTenant::query()->findOrFail($this->user->selected_tenant_id)->addMember($other, Profile::User->value);
    zzCountingMcpAccess(refused: [(int) $other->getKey()]);
    $names = fn(): array => array_map(fn(Tool $tool): string => $tool->name(), app(McpToolsService::class)->forUser()->tools);

    expect($names())->toContain('zz_echo');

    $this->actingAs($other, 'noerd');

    expect($names())->not->toContain('zz_echo');
});
