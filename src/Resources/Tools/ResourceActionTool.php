<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Noerd\Mcp\Resources\RunsResourceGateway;
use Noerd\Resources\ResourceAction;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;

class ResourceActionTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey, private readonly string $action)
    {
        $this->resource = $resourceKey;
        $this->name = $action;
    }

    public function description(): string
    {
        $definition = $this->definition();
        $description = $definition?->description ?? '';

        // An agent asks nobody: it is told the step needs care.
        if ($definition?->confirm !== null) {
            $description = mb_trim($description . ($this->channel === ResourceContext::AGENT ? ' This step is marked as needing care: ' : ' Ask the user first: ') . __($definition->confirm));
        }

        return $description;
    }

    public function annotations(): array
    {
        $definition = $this->definition();

        return [...parent::annotations(), 'destructiveHint' => $definition !== null && ($definition->destructive || $definition->confirm !== null)];
    }

    public function handle(Request $request): Response
    {
        return $this->perform(function (ResourceGateway $gateway, ResourceContext $context) use ($request): array {
            $needsRecord = $this->definition()?->needsRecord ?? false;
            $result = $gateway->act(
                $this->resource,
                $this->action,
                $context,
                $needsRecord ? $this->identifierOf($request) : null,
                Arr::except($request->all(), $needsRecord ? $this->identifierNames() : []),
            );

            if ($result->isSilent() && $result->subject !== null) {
                return $this->written($gateway, $context, $result->subject->fresh() ?? $result->subject);
            }

            return $this->facts($result);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        $definition = $this->definition();
        $properties = $definition?->needsRecord ? $this->identifierSchemas($schema) : [];

        foreach ($definition?->fields($this->channel) ?? [] as $field) {
            $properties[$field->name] = $field->schema($schema, true);
        }

        return $properties;
    }

    private function definition(): ?ResourceAction
    {
        foreach ($this->resource()->actions() as $action) {
            if ($action->name === $this->action) {
                return $action;
            }
        }

        return null;
    }
}
