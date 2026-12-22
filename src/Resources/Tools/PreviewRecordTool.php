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
 * What the form fills in by itself after one of its reactive fields was set.
 */
#[IsReadOnly]
class PreviewRecordTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'preview_' . $this->resource()->key();
    }

    public function description(): string
    {
        return 'Answers the fields the form of a ' . $this->resource()->label() . ' would fill in after one field was set. '
            . 'For the fields the describe tool marks as reactive. Nothing is stored: pass the answer on to create or update.';
    }

    public function handle(Request $request): Response
    {
        $id = $request->get('id');
        $id = $id === null ? null : ($this->resource()->hasIntegerKey() ? (int) $id : (string) $id);

        return $this->perform(fn(ResourceGateway $gateway, ResourceContext $context): array => [
            'values' => (object) $gateway->preview($this->resource, $context, (array) $request->get('values'), (string) $request->get('field'), $id),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => ($this->resource()->hasIntegerKey() ? $schema->integer() : $schema->string())->description('The stored record being changed; leave it out for a new one.'),
            'field' => $schema->string()->description('The name of the field that was set.')->required(),
            'values' => $schema->object()->description('The fields as they stand, the one that was set among them.')->required(),
        ];
    }
}
