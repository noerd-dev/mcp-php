<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools\Concerns;

use Closure;
use InvalidArgumentException;
use Laravel\Mcp\Response;
use Noerd\Helpers\NoerdAuth;
use Noerd\Http\Refusal;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Resources\Answer;
use Noerd\Resources\Download;
use Noerd\Resources\ResourceChannelLimits;
use Noerd\Resources\ResourceContext;
use Noerd\Services\TenantContextService;
use Throwable;

/**
 * The channel a generic tool serves and the tenant a call runs in.
 */
trait ActsOnChannel
{
    use ActsForNoerdUser {
        tenantId as private currentTenantId;
    }

    protected string $channel = ResourceContext::MCP;

    /** Null on the MCP endpoint. */
    protected ?int $fixedTenantId = null;

    public function onChannel(string $channel, ?int $tenantId = null): static
    {
        $this->channel = $channel;
        $this->fixedTenantId = $tenantId;

        return $this;
    }

    protected function context(int $tenantId): ResourceContext
    {
        $user = NoerdAuth::user();

        return $this->channel === ResourceContext::AGENT && $user !== null
            ? ResourceContext::agent($tenantId, $user)
            : new ResourceContext($tenantId, $this->channel, user: $user);
    }

    protected function tenantId(): ?int
    {
        return $this->fixedTenantId ?? $this->currentTenantId();
    }

    /**
     * One call in its tenant and within the limit of the channel; a refusal is answered as an error, any other exception is thrown on.
     *
     * @param  Closure(ResourceContext): (Response|array<string, mixed>)  $work
     * @param  string|null  $notFound  the text of a record that does not exist
     */
    protected function respond(Closure $work, ?string $notFound = null): Response
    {
        return $this->inTenant(function (int $tenantId) use ($work, $notFound): Response {
            $context = $this->context($tenantId);

            if (! ResourceChannelLimits::attempt($this->channel, $context)) {
                return Response::error(__('Too many requests. Wait a minute and try again.'));
            }

            try {
                $result = $work($context);
            } catch (Throwable $exception) {
                return Response::error((Refusal::of($exception, $notFound) ?? throw $exception)->text());
            }

            return $result instanceof Response ? $result : $this->answer($result);
        });
    }

    /**
     * A value a lookup or a tool answers: a file as its link, a small text file with its text.
     *
     * @return array<string, mixed>
     */
    protected function value(mixed $value): array
    {
        if ($value instanceof Download) {
            $text = $value->text();

            return ['file' => $value->keep(), ...($text === null ? [] : ['content' => $text])];
        }

        return is_array($value) ? $value : ['value' => $value];
    }

    /**
     * What a step told; a dialog that follows is named as the tool to call.
     *
     * @return array<string, mixed>
     */
    protected function facts(Answer $answer): array
    {
        $facts = $answer->toArray();

        return $answer->then === null ? $facts : [...$facts, 'then' => ['tool' => $answer->then['dialog'], ...$answer->then]];
    }

    /**
     * @param  Closure(int): Response  $work
     */
    private function inTenant(Closure $work): Response
    {
        $user = NoerdAuth::user();

        if ($user === null) {
            return $this->forbidden();
        }

        if ($this->fixedTenantId !== null) {
            return TenantContextService::run($this->fixedTenantId, fn(): Response => $work($this->fixedTenantId));
        }

        $mcpTenantsService = app(McpTenantsService::class);

        try {
            $tenantId = $mcpTenantsService->require($user);
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        }

        return $mcpTenantsService->run($tenantId, fn(): Response => $work($tenantId));
    }
}
