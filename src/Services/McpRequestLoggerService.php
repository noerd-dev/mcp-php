<?php

declare(strict_types=1);

namespace Noerd\Mcp\Services;

use Illuminate\Http\Request;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Noerd\Helpers\LayoutFields;
use Noerd\Helpers\SecretNames;
use Noerd\Layout\FieldNames;
use Noerd\Mcp\Enums\McpRequestStatus;
use Noerd\Mcp\Http\Middleware\ActAsNoerdUser;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Models\McpUser;
use Noerd\Resources\Definition\DialogFields;
use Noerd\Resources\Definition\ResourceDirectory;
use Noerd\Resources\Dialog;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRegistry;
use Noerd\Services\TenantContextService;
use Noerd\Settings\SettingsRegistry;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Writes every MCP access to `mcp_requests`; logging never breaks a request.
 */
class McpRequestLoggerService
{
    /** The name laravel/mcp gives the tool that runs the tools of the catalog. */
    private const CATALOG_TOOL = 'execute_tools';

    /** @var list<string>|null */
    private ?array $secretFields = null;

    /**
     * Null for a request that is not logged.
     */
    public function record(Request $request, Response $response, int $durationMs): ?McpRequest
    {
        try {
            $payload = $request->json()->all();

            $method = is_string($payload['method'] ?? null) ? $payload['method'] : null;

            if ($method === 'ping' || ($method !== null && str_starts_with($method, 'notifications/'))) {
                return null;
            }

            $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];
            [$status, $error] = $this->outcome($response->getStatusCode(), (string) $response->getContent());
            $tenantId = app(McpTenantsService::class)->loggedTenant($request);
            [$clientId, $clientName] = $this->client($request);

            $attributes = [
                'tenant_id' => $tenantId,
                'user_id' => $request->attributes->get(ActAsNoerdUser::USER_ATTRIBUTE) ?? $request->user()?->getAuthIdentifier(),
                'client_id' => $clientId,
                'client_name' => $clientName,
                'method' => $method === null ? null : mb_substr($method, 0, 100),
                'tool' => $method === 'tools/call' ? $this->toolOf($params) : null,
                'arguments' => $method === 'tools/call' ? $this->arguments($params['arguments'] ?? null) : null,
                'status' => $status,
                'http_status' => $response->getStatusCode(),
                'error' => $error,
                'duration_ms' => max(0, $durationMs),
                'ip' => $request->ip(),
            ];

            // Saved quietly: the tenant stamp would file a row of no tenant under the person's default tenant.
            if ($tenantId === null) {
                $mcpRequest = new McpRequest($attributes);
                TenantContextService::system(fn() => $mcpRequest->saveQuietly());

                return $mcpRequest;
            }

            return TenantContextService::run((int) $tenantId, fn(): McpRequest => McpRequest::create($attributes));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * The outcome of a streamed answer, known only once it was sent.
     */
    public function complete(McpRequest $mcpRequest, string $sent): void
    {
        try {
            foreach (explode("\n", $sent) as $line) {
                if (! str_starts_with($line, 'data: ')) {
                    continue;
                }

                [$status, $error] = $this->outcome($mcpRequest->http_status, mb_substr($line, 6));

                if ($status !== McpRequestStatus::Ok) {
                    TenantContextService::system(fn() => $mcpRequest->forceFill(['status' => $status, 'error' => $error])->saveQuietly());

                    return;
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<int|string, mixed>  $fields
     * @return list<string>
     */
    private static function passwordFields(array $fields): array
    {
        $names = [];

        LayoutFields::walk($fields, function (array $field) use (&$names): void {
            $name = FieldNames::of($field);

            if ($name !== null && ($field['type'] ?? null) === 'password') {
                $names[] = $name;
            }
        });

        return $names;
    }

    /**
     * The called tool; a call of `execute_tools` names the catalog tools it was to run.
     *
     * @param  array<string, mixed>  $params
     */
    private function toolOf(array $params): ?string
    {
        if (! is_string($params['name'] ?? null)) {
            return null;
        }

        $calls = $params['name'] === self::CATALOG_TOOL ? ($params['arguments']['calls'] ?? null) : null;
        $tools = array_filter(is_array($calls) ? array_column($calls, 'name') : [], is_string(...));

        return mb_substr($tools === [] ? $params['name'] : implode(', ', array_unique($tools)), 0, 255);
    }

    /**
     * @return array{0: McpRequestStatus, 1: ?string}
     */
    private function outcome(int $httpStatus, string $content): array
    {
        $decoded = json_decode($content, true);
        $decoded = is_array($decoded) ? $decoded : [];

        if ($httpStatus >= 400) {
            return [
                in_array($httpStatus, [401, 403, 404], true) ? McpRequestStatus::Refused : McpRequestStatus::Error,
                $this->message($decoded['message'] ?? $decoded['error']['message'] ?? null),
            ];
        }

        if (is_array($decoded['error'] ?? null)) {
            return [McpRequestStatus::Error, $this->message($decoded['error']['message'] ?? null)];
        }

        if (($decoded['result']['isError'] ?? false) === true) {
            return [McpRequestStatus::Error, $this->message($this->failedCall($decoded['result']['content'][0]['text'] ?? null))];
        }

        return [McpRequestStatus::Ok, null];
    }

    private function message(mixed $message): ?string
    {
        return is_string($message) ? mb_substr($message, 0, 2000) : null;
    }

    /**
     * The catalog runner wraps the results of its calls: the text of the one that failed.
     */
    private function failedCall(mixed $text): mixed
    {
        $results = is_string($text) ? (json_decode($text, true)['results'] ?? null) : null;

        foreach (is_array($results) ? $results : [] as $result) {
            if (($result['isError'] ?? false) === true) {
                return $result['content'][0]['text'] ?? $text;
            }
        }

        return $text;
    }

    /**
     * A value under a secret name ({@see SecretNames}) a write-only field or a password field of a dialog or settings form reads `[redacted]` at any depth.
     *
     * @return array<string, mixed>|null
     */
    private function arguments(mixed $arguments): ?array
    {
        if (! is_array($arguments) || $arguments === []) {
            return null;
        }

        $arguments = SecretNames::redact($arguments, $this->secretFields());

        $json = (string) json_encode($arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $limit = max(256, (int) config('noerd-mcp.log.max_argument_bytes', 4000));

        if (mb_strlen($json, '8bit') <= $limit) {
            return $arguments;
        }

        return ['_truncated' => true, '_preview' => mb_strcut($json, 0, $limit)];
    }

    /**
     * @return list<string>
     */
    private function secretFields(): array
    {
        if ($this->secretFields !== null) {
            return $this->secretFields;
        }

        $names = [];
        $resourceDirectory = app(ResourceDirectory::class);
        $dialogs = array_values($resourceDirectory->standaloneDialogs());

        foreach (app(ResourceRegistry::class)->all() as $resource) {
            $dialogs = [...$dialogs, ...array_column($resourceDirectory->actionsOf($resource::class), 'class')];

            foreach ($resource->opensChannel(ResourceContext::MCP) ? $resource->fields() : [] as $field) {
                if ($field->isWriteOnly()) {
                    $names[] = $field->name;
                }
            }
        }

        foreach ($dialogs as $class) {
            $step = app($class);

            if ($step instanceof Dialog) {
                $names = [...$names, ...self::passwordFields(DialogFields::config($step->yaml(), ResourceContext::MCP))];
            }
        }

        $settingsRegistry = app(SettingsRegistry::class);

        foreach ($settingsRegistry->openFor(ResourceContext::MCP) as $key) {
            $names = [...$names, ...self::passwordFields((array) ($settingsRegistry->get($key)->layout()['fields'] ?? []))];
        }

        return $this->secretFields = array_values(array_unique($names));
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function client(Request $request): array
    {
        $user = $request->user();
        $token = $user instanceof McpUser ? $user->token() : null;
        $clientId = $token instanceof AccessToken ? $token->oauth_client_id : null;

        if (! is_string($clientId) || $clientId === '') {
            return [null, null];
        }

        $name = Passport::clientModel()::query()->whereKey($clientId)->value('name');

        return [mb_substr($clientId, 0, 100), is_string($name) ? mb_substr($name, 0, 255) : null];
    }
}
