<?php

declare(strict_types=1);

namespace Noerd\Mcp\Settings\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Noerd\Mcp\Settings\RunsSettingsGateway;
use Noerd\Resources\ResourceContext;
use Noerd\Settings\SettingsGateway;

#[IsReadOnly]
class GetSettingsTool extends Tool
{
    use RunsSettingsGateway;

    protected string $name = 'get_settings';

    public function description(): string
    {
        return 'Reads the current values of one settings of the company, by field name.';
    }

    public function handle(Request $request): Response
    {
        return $this->perform(function (SettingsGateway $gateway, ResourceContext $context) use ($request): array {
            [$key, $settings] = $this->settingsOf($request);

            return ['key' => $key, 'values' => $this->shown($settings, $gateway->read($key, $context))];
        });
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->keySchema($schema);
    }
}
