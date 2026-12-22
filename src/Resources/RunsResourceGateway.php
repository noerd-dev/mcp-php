<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Noerd\Mcp\Services\McpTenantsService;
use Noerd\Mcp\Tools\Concerns\ActsOnChannel;
use Noerd\Models\NoerdTenant;
use Noerd\Resources\Field;
use Noerd\Resources\Resource;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;
use Noerd\Resources\ResourceRegistry;

/**
 * The flow of every generic record tool: a ResourceGateway call in the tenant of {@see McpTenantsService}, every refusal answered as an error.
 */
trait RunsResourceGateway
{
    use ActsOnChannel;

    /**
     * An update asks a field under this prefix when the field also names the record (`number` → `new_number`).
     */
    protected const RENAMED = 'new_';

    protected string $resource;

    public function title(): string
    {
        return Str::headline($this->name);
    }

    protected function resource(): Resource
    {
        return app(ResourceRegistry::class)->get($this->resource);
    }

    /**
     * @param  Closure(ResourceGateway, ResourceContext): (Response|array<string, mixed>)  $work
     */
    protected function perform(Closure $work): Response
    {
        return $this->respond(
            fn(ResourceContext $context): Response|array => $work(app(ResourceGateway::class), $context),
            __('The :record does not exist.', ['record' => $this->resource()->label()]),
        );
    }

    /**
     * While the tenant is open, the fields the resource declares itself decide.
     *
     * @return list<Field>
     */
    protected function writableFields(bool $creating): array
    {
        $tenantId = $this->tenantId();

        return $tenantId === null
            ? array_values(array_filter($this->resource()->fields(), fn(Field $field): bool => ! $field->isReadOnly() && ($creating || ! $field->isCreateOnly())))
            : app(ResourceGateway::class)->writableFields($this->resource, $this->context($tenantId), $creating);
    }

    /**
     * @param  list<Field>  $fields
     * @return array<string, mixed>
     */
    protected function fieldSchemas(JsonSchema $schema, array $fields, bool $creating): array
    {
        $properties = [];

        foreach ($fields as $field) {
            if (! str_contains($field->name, '.')) {
                $properties[$field->name] = $field->schema($schema, $creating);
            }
        }

        if (array_any($fields, fn(Field $field): bool => str_starts_with($field->name, 'custom_attributes.'))) {
            $properties['custom_attributes'] ??= $schema->object()->description('Fields of the company, by key (see the describe tool).');
        }

        return $properties;
    }

    /**
     * A type whose detail YAML is closed for MCP answers with the id only.
     *
     * @return array<string, mixed>
     */
    protected function written(ResourceGateway $gateway, ResourceContext $context, Model $record): array
    {
        $answer = $gateway->answerOf($record);
        $values = [...$gateway->written($this->resource, $context, $record), 'company' => $this->company($context->tenantId)];

        return $answer === null ? $values : [...$values, 'answer' => $answer];
    }

    /**
     * @return array<string, mixed>
     */
    protected function identifierSchemas(JsonSchema $schema): array
    {
        return $this->fieldSchemas($schema, $this->resource()->identifierFields(), creating: true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function identifierOf(Request $request): array
    {
        return Arr::only($request->all(), $this->identifierNames());
    }

    /**
     * @return list<string>
     */
    protected function identifierNames(): array
    {
        return array_map(fn(Field $field): string => $field->name, $this->resource()->identifierFields());
    }

    /**
     * @return array{id: int, name: string|null}
     */
    private function company(int $tenantId): array
    {
        return ['id' => $tenantId, 'name' => NoerdTenant::query()->whereKey($tenantId)->value('name')];
    }
}
