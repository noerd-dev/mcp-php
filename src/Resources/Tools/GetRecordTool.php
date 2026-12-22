<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Noerd\Mcp\Resources\RunsResourceGateway;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;

#[IsReadOnly]
class GetRecordTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'get_' . $this->resource()->key();
    }

    public function description(): string
    {
        return 'Reads one ' . $this->resource()->label() . ' with every field. ' . $this->resource()->about();
    }

    public function handle(Request $request): Response
    {
        return $this->perform(fn(ResourceGateway $gateway, ResourceContext $context): array => $gateway->read(
            $this->resource,
            $context,
            $this->identifierOf($request),
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->identifierSchemas($schema);
    }
}
