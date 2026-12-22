<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Tool;
use Noerd\Mcp\Lint\DuplicateToolNamesLinter;
use Noerd\Mcp\Services\McpServerRegistryService;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Mcp\Tests\Concerns\InteractsWithMcpFixtures;
use Noerd\Mcp\Tests\Fixtures\ZzReservedServer;
use Noerd\Mcp\Tests\Fixtures\ZzTwinServer;
use Noerd\Mcp\Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class, InteractsWithMcpFixtures::class);

beforeEach(function (): void {
    $this->zzRegisterServer();
    createNoerdUserForApp(self::ZZ_APP);
});

it('reports nothing while every tool name is unique', function (): void {
    expect(collect(app(DuplicateToolNamesLinter::class)->lint())->pluck('location'))->not->toContain('zz_echo')->not->toContain('zz_fail');
});

it('reports two tools of one name', function (): void {
    app(McpServerRegistryService::class)->register('zz-twin', ZzTwinServer::class, self::ZZ_APP, 'Zz Twin', 'Shadows zz_echo.');

    $issue = collect(app(DuplicateToolNamesLinter::class)->lint())->firstWhere('location', 'zz_echo');

    expect($issue['severity'])->toBe('error')
        ->and($issue['message'])->toContain('ZzEchoServer', 'ZzTwinServer')
        ->and($issue['file'])->toEndWith('ZzTwinServer.php');
});

it('keeps the names of the catalog tools for the catalog', function (): void {
    app(McpServerRegistryService::class)->register('zz-reserved', ZzReservedServer::class, self::ZZ_APP, 'Zz Reserved', 'Takes search_tools.');
    $this->actingAs(createNoerdUserForApp(self::ZZ_APP), 'noerd');

    expect(collect(app(DuplicateToolNamesLinter::class)->lint())->firstWhere('location', 'search_tools')['message'] ?? null)->toContain('ZzReservedServer')
        ->and(array_map(fn(Tool $tool): string => $tool->name(), app(McpToolsService::class)->forUser()->tools))->toContain('zz_echo')->not->toContain('search_tools');
});

it('fails noerd:lint on two tools of one name', function (): void {
    app(McpServerRegistryService::class)->register('zz-twin', ZzTwinServer::class, self::ZZ_APP, 'Zz Twin', 'Shadows zz_echo.');

    $this->artisan('noerd:lint', ['--project-only' => true])
        ->expectsOutputToContain('zz_echo')
        ->assertFailed();
});
