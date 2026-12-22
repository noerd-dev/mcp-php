<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Noerd\Mcp\Enums\McpRequestStatus;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Services\McpRequestLoggerService;
use Noerd\Mcp\Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $payload
 */
function zzLogRequest(array $payload, Response $response, ?int $tenantId = null, ?int $userId = null): ?McpRequest
{
    $request = Request::create('/mcp', 'POST', content: (string) json_encode($payload));
    $request->headers->set('Content-Type', 'application/json');
    $request->attributes->set(ActAsNoerdUser::TENANT_ATTRIBUTE, $tenantId);
    $request->attributes->set(ActAsNoerdUser::USER_ATTRIBUTE, $userId);

    app(McpRequestLoggerService::class)->record($request, $response, 12);

    return McpRequest::query()->acrossTenants()->latest('id')->first();
}

/**
 * @param  array<string, mixed>  $result
 */
function zzRpcResult(array $result): Response
{
    return new Response((string) json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => $result]), 200, ['Content-Type' => 'application/json']);
}

beforeEach(function (): void {
    $this->user = createNoerdUserForApp('ZZMCP');
    $this->tenantId = (int) $this->user->selected_tenant_id;
});

it('logs no ping and no notification', function (string $method): void {
    expect(zzLogRequest(['jsonrpc' => '2.0', 'method' => $method], zzRpcResult([]), $this->tenantId, $this->user->id))->toBeNull();
})->with([
    'ping' => 'ping',
    'a notification' => 'notifications/initialized',
]);

it('names the catalog tools a call of execute_tools runs and redacts their secrets at any depth', function (): void {
    $log = zzLogRequest([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'execute_tools', 'arguments' => ['calls' => [
            ['name' => 'update_settings', 'arguments' => ['values' => ['smtp_password' => 's3cret', 'host' => 'mail.test']]],
            ['name' => 'list_zz_notes', 'arguments' => ['client_secret' => 'abc']],
        ]]],
    ], zzRpcResult(['content' => []]), $this->tenantId, $this->user->id);

    expect($log->tool)->toBe('update_settings, list_zz_notes')
        ->and($log->tenant_id)->toBe($this->tenantId)
        ->and($log->user_id)->toBe($this->user->id)
        ->and($log->status)->toBe(McpRequestStatus::Ok)
        ->and($log->arguments['calls'][0]['arguments']['values'])->toEqual(['smtp_password' => '[redacted]', 'host' => 'mail.test'])
        ->and($log->arguments['calls'][1]['arguments'])->toBe(['client_secret' => '[redacted]']);
});

it('logs a refusal, a JSON-RPC error and a failing tool with their message', function (Response $response, McpRequestStatus $status, string $message): void {
    $log = zzLogRequest(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'zz_echo']], $response, $this->tenantId, $this->user->id);

    expect($log->status)->toBe($status)
        ->and($log->error)->toBe($message)
        ->and($log->http_status)->toBe($response->getStatusCode());
})->with([
    'refused' => [fn(): Response => new Response('{"message":"Zz forbidden."}', 403), McpRequestStatus::Refused, 'Zz forbidden.'],
    'json-rpc error' => [fn(): Response => new Response('{"jsonrpc":"2.0","id":1,"error":{"code":-32602,"message":"Zz unknown tool."}}', 200), McpRequestStatus::Error, 'Zz unknown tool.'],
    'tool error' => [fn(): Response => zzRpcResult(['isError' => true, 'content' => [['type' => 'text', 'text' => 'Zz failed.']]]), McpRequestStatus::Error, 'Zz failed.'],
]);

it('files a request of no tenant under no tenant', function (): void {
    $log = zzLogRequest(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], zzRpcResult([]), null, $this->user->id);

    expect($log->tenant_id)->toBeNull()
        ->and($log->method)->toBe('tools/list')
        ->and($log->tool)->toBeNull()
        ->and($log->arguments)->toBeNull();
});
