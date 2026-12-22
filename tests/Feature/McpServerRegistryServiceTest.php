<?php

declare(strict_types=1);

use Noerd\Mcp\Services\McpServerRegistryService;
use Noerd\Mcp\Tests\Fixtures\ZzEchoServer;
use Noerd\Mcp\Tests\TestCase;

uses(TestCase::class);

it('holds a registered server under its key', function (): void {
    $mcpServerRegistryService = new McpServerRegistryService();
    $mcpServerRegistryService->register('zz-echo', ZzEchoServer::class, 'ZZMCP', 'Zz Echo');

    expect($mcpServerRegistryService->all())->toHaveKeys(['zz-echo'])->toHaveCount(1)
        ->and($mcpServerRegistryService->all()['zz-echo'])
        ->serverClass->toBe(ZzEchoServer::class)
        ->apps->toBe(['ZZMCP']);
});

it('refuses a key that is not kebab-case', function (string $key): void {
    (new McpServerRegistryService())->register($key, ZzEchoServer::class, 'ZZMCP', 'Zz Echo');
})->with(['Zz-Echo', 'zz_echo', '-zz', ''])->throws(InvalidArgumentException::class, 'must be kebab-case');
