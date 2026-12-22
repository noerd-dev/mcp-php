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

/**
 * What a field of the form may be set to: the choices of its select or the records it refers to.
 */
#[IsReadOnly]
class ListOptionsTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'list_' . $this->resource()->key() . '_options';
    }

    public function description(): string
    {
        return 'Lists what a field of a ' . $this->resource()->label() . ' may be set to: each value with its label. '
            . 'For the fields the describe tool marks with has_options.';
    }

    public function handle(Request $request): Response
    {
        return $this->perform(fn(ResourceGateway $gateway, ResourceContext $context): array => [
            'options' => $gateway->options($this->resource, $context, (string) $request->get('field'), $request->filled('search') ? (string) $request->get('search') : null),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'field' => $schema->string()->description('The name of the field.')->required(),
            'search' => $schema->string()->description('Only the options containing this text.'),
        ];
    }
}
