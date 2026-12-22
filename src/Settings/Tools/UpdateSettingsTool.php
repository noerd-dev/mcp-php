<?php

declare(strict_types=1);

namespace Noerd\Mcp\Settings\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Noerd\Mcp\Settings\RunsSettingsGateway;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRefusedException;
use Noerd\Settings\SettingsGateway;

#[IsIdempotent]
class UpdateSettingsTool extends Tool
{
    use RunsSettingsGateway;

    protected string $name = 'update_settings';

    public function description(): string
    {
        return 'Changes one settings of the company. Only the fields passed change; '
            . 'describe_settings names the fields and which are read-only.';
    }

    public function handle(Request $request): Response
    {
        return $this->perform(function (SettingsGateway $gateway, ResourceContext $context) use ($request): array {
            [$key, $settings] = $this->settingsOf($request);
            $sent = $request->get('values');

            if (! is_array($sent) || $sent === []) {
                throw new ResourceRefusedException(__('Pass the fields to change in values.'));
            }

            return ['key' => $key, 'values' => $this->shown($settings, $gateway->update($key, $context, $sent))];
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->keySchema($schema),
            'values' => $schema->object()->description('The fields to change, by name (see describe_settings).')->required(),
        ];
    }
}
