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
class DescribeResourceTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'describe_' . $this->resource()->plural();
    }

    public function description(): string
    {
        return 'Describes the ' . $this->resource()->label() . ' records of the company: every field with its type, '
            . 'whether it is required or read-only, its allowed values, the search, sort and filters, the lists (views) with what each searches and answers, and what you may do. '
            . 'Fields of the company (custom attributes) differ per company.';
    }

    public function handle(Request $request): Response
    {
        return $this->perform(fn(ResourceGateway $gateway, ResourceContext $context): array => $gateway->schema($this->resource, $context));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
