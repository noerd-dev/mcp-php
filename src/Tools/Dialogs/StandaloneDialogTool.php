<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tools\Dialogs;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Noerd\Exceptions\DialogNotFoundException;
use Noerd\Mcp\Tools\Concerns\ActsOnChannel;
use Noerd\Resources\Definition\DialogFields;
use Noerd\Resources\Dialog;
use Noerd\Resources\DialogGateway;
use Noerd\Resources\ResourceContext;

/**
 * A dialog without a resource, run through the {@see DialogGateway}: the tool is named after the dialog.
 */
class StandaloneDialogTool extends Tool
{
    use ActsOnChannel;

    public function __construct(private readonly string $dialog)
    {
        $this->name = $dialog;
    }

    public function title(): string
    {
        return Str::headline($this->name);
    }

    public function description(): string
    {
        $dialog = $this->definition();
        $description = $dialog?->description() ?? '';
        $confirm = $dialog?->confirmation();

        return $confirm === null ? $description : mb_trim($description . ' Ask the user first: ' . __($confirm));
    }

    public function schema(JsonSchema $schema): array
    {
        $dialog = $this->definition();
        $properties = [];

        foreach ($dialog === null ? [] : DialogFields::forDialog($dialog->yaml(), $this->channel) as $field) {
            $properties[$field->name] = $field->schema($schema, true);
        }

        return $properties;
    }

    public function annotations(): array
    {
        $definition = $this->definition();

        return [...parent::annotations(), 'destructiveHint' => $definition !== null && ($definition->destructive() || $definition->confirmation() !== null)];
    }

    public function handle(Request $request): Response
    {
        return $this->respond(fn(ResourceContext $context): array => $this->facts(app(DialogGateway::class)->act($this->dialog, $context, $request->all())));
    }

    private function definition(): ?Dialog
    {
        try {
            return app(DialogGateway::class)->dialog($this->dialog);
        } catch (DialogNotFoundException) {
            return null;
        }
    }
}
