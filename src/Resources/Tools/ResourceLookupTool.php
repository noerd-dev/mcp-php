<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Noerd\Mcp\Resources\RunsResourceGateway;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;
use Noerd\Resources\ResourceLookup;

#[IsReadOnly]
class ResourceLookupTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey, private readonly string $lookup)
    {
        $this->resource = $resourceKey;
        $this->name = $lookup;
    }

    public function description(): string
    {
        return $this->definition()?->description ?? '';
    }

    public function handle(Request $request): Response
    {
        return $this->perform(function (ResourceGateway $gateway, ResourceContext $context) use ($request): array {
            $needsRecord = $this->definition()?->needsRecord ?? false;
            $value = $gateway->lookup(
                $this->resource,
                $this->lookup,
                $context,
                $needsRecord ? $this->identifierOf($request) : null,
                Arr::except($request->all(), $needsRecord ? $this->identifierNames() : []),
            );

            return $this->value($value);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        $definition = $this->definition();
        $properties = $definition?->needsRecord ? $this->identifierSchemas($schema) : [];

        foreach ($definition->parameters ?? [] as $field) {
            $properties[$field->name] = $field->schema($schema, true);
        }

        return $properties;
    }

    private function definition(): ?ResourceLookup
    {
        foreach ($this->resource()->lookups() as $lookup) {
            if ($lookup->name === $this->lookup) {
                return $lookup;
            }
        }

        return null;
    }
}
