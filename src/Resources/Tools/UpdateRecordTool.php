<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Noerd\Mcp\Resources\RunsResourceGateway;
use Noerd\Resources\Field;
use Noerd\Resources\Operation;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;

#[IsIdempotent]
class UpdateRecordTool extends Tool
{
    use RunsResourceGateway;

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'update_' . $this->resource()->key();
    }

    public function description(): string
    {
        return mb_trim('Changes a ' . $this->resource()->label() . '. Only the fields passed change. '
            . 'Pass the `version` you read to refuse the change when somebody changed the record in the meantime. '
            . $this->resource()->hint(Operation::Update));
    }

    public function handle(Request $request): Response
    {
        return $this->perform(function (ResourceGateway $gateway, ResourceContext $context) use ($request): array {
            $record = $gateway->update($this->resource, $context, $this->identifierOf($request), $this->changesOf($request));

            return $this->written($gateway, $context, $record);
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->identifierSchemas($schema),
            ResourceGateway::VERSION => $schema->string()->description('Optional: the version the record had when you read it.'),
            ...$this->fieldSchemas(
                $schema,
                array_map(
                    fn(Field $field): Field => in_array($field->name, $this->identifierNames(), true) ? $field->renamed(self::RENAMED . $field->name) : $field,
                    $this->writableFields(creating: false),
                ),
                creating: false,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function changesOf(Request $request): array
    {
        $changes = Arr::except($request->all(), $this->identifierNames());

        foreach ($this->identifierNames() as $name) {
            if (array_key_exists(self::RENAMED . $name, $changes)) {
                $changes[$name] = $changes[self::RENAMED . $name];
                unset($changes[self::RENAMED . $name]);
            }
        }

        return $changes;
    }
}
