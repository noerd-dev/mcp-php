<?php

declare(strict_types=1);

namespace Noerd\Mcp\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Mcp\Services\McpRequestLoggerService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Logs every request of an authenticated person through {@see McpRequestLoggerService}; goes after {@see AuthenticateMcpUser} and before {@see ActAsNoerdUser}, so its refusals are logged too.
 */
class LogMcpRequest
{
    public function __construct(private readonly McpRequestLoggerService $mcpRequestLoggerService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);

        $response = $next($request);

        $mcpRequest = $this->mcpRequestLoggerService->record($request, $response, (int) round((hrtime(true) - $startedAt) / 1_000_000));

        if ($mcpRequest !== null && $response instanceof StreamedResponse) {
            $this->completeOnceSent($response, $mcpRequest);
        }

        return $response;
    }

    private function completeOnceSent(StreamedResponse $response, McpRequest $mcpRequest): void
    {
        $stream = $response->getCallback();

        if ($stream === null) {
            return;
        }

        $response->setCallback(function () use ($stream, $mcpRequest): void {
            $sent = '';

            ob_start(function (string $buffer) use (&$sent): string {
                $sent .= $buffer;

                return $buffer;
            });

            try {
                $stream();
            } finally {
                ob_end_flush();
            }

            $this->mcpRequestLoggerService->complete($mcpRequest, $sent);
        });
    }
}
