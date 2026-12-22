<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools\CustomPages;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Noerd\CustomPages\CustomPage;
use Noerd\CustomPages\CustomPageGateway;
use Noerd\CustomPages\CustomPageTool;
use Noerd\Mcp\Tools\Concerns\ActsOnChannel;
use Noerd\Resources\ResourceContext;
use Noerd\Services\CustomPageDirectoryService;

/**
 * A #[Tool] method of a custom page, run through the {@see CustomPageGateway}.
 */
class CustomPageMethodTool extends Tool
{
    use ActsOnChannel;

    public function __construct(private readonly string $customKey, private readonly string $method)
    {
        $this->name = CustomPageTools::toolName($customKey, $method);
    }

    public function title(): string
    {
        return Str::headline($this->name);
    }

    public function description(): string
    {
        $definition = $this->definition();

        return mb_trim(($definition->description ?? '') . ($this->needsCare($definition) ? ' Ask the user first.' : ''));
    }

    public function annotations(): array
    {
        $definition = $this->definition();

        return $definition?->readOnly === true
            ? [...parent::annotations(), 'readOnlyHint' => true]
            : [...parent::annotations(), 'destructiveHint' => $this->needsCare($definition)];
    }

    public function schema(JsonSchema $schema): array
    {
        $properties = [];

        if ($this->custom()->resource() !== null) {
            $properties[CustomPageTool::RECORD] = ($this->hasIntegerRecord() ? $schema->integer() : $schema->string())
                ->description('The id of the record the page shows.')
                ->required();
        }

        foreach ($this->definition()?->inputs() ?? [] as $field) {
            $properties[$field->name] = $field->schema($schema, true);
        }

        return $properties;
    }

    public function handle(Request $request): Response
    {
        return $this->respond(function (ResourceContext $context) use ($request): array {
            $id = $request->get(CustomPageTool::RECORD);
            $answer = app(CustomPageGateway::class)->run(
                $this->customKey,
                $this->method,
                $context,
                is_scalar($id) ? ($this->hasIntegerRecord() ? (int) $id : (string) $id) : null,
                Arr::except($request->all(), [CustomPageTool::RECORD]),
            );

            return [...$this->value($answer->value), ...array_filter(['message' => $answer->message, 'url' => $answer->url], fn(?string $value): bool => $value !== null)];
        });
    }

    private function custom(): CustomPage
    {
        return app(CustomPageDirectoryService::class)->get($this->customKey);
    }

    private function definition(): ?CustomPageTool
    {
        return $this->custom()->tools()[$this->method] ?? null;
    }

    private function needsCare(?CustomPageTool $definition): bool
    {
        return $definition !== null && ! $definition->readOnly && ($definition->destructive || $definition->confirm !== null);
    }

    private function hasIntegerRecord(): bool
    {
        $resource = $this->custom()->resource();

        return $resource === null || app($resource)->hasIntegerKey();
    }
}
