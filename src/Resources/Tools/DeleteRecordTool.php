<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Noerd\Mcp\Resources\RunsResourceGateway;
use Noerd\Resources\Operation;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;

#[IsDestructive]
class DeleteRecordTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'delete_' . $this->resource()->key();
    }

    public function description(): string
    {
        return mb_trim('Deletes a ' . $this->resource()->label() . '. A record other records depend on is NOT deleted: '
            . 'the answer names the reason — tell it to the user. ' . $this->resource()->hint(Operation::Delete));
    }

    public function handle(Request $request): Response
    {
        return $this->perform(function (ResourceGateway $gateway, ResourceContext $context) use ($request): array {
            $identifier = $this->identifierOf($request);
            $answer = $gateway->delete($this->resource, $context, $identifier);

            return ['deleted' => true, 'type' => $this->resource, ...$identifier, ...($answer === null ? [] : ['answer' => $answer])];
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->identifierSchemas($schema);
    }
}
