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
class DescribeSettingsTool extends Tool
{
    use RunsSettingsGateway;

    protected string $name = 'describe_settings';

    public function description(): string
    {
        return 'Lists the settings of the company you may read (by key) with their fields: name, label, type, help text, '
            . 'allowed values and whether a field is read-only — and whether you may change them.';
    }

    public function handle(Request $request): Response
    {
        return $this->perform(fn(SettingsGateway $gateway, ResourceContext $context): array => [
            'settings' => array_values(array_map(
                fn(string $key): array => $gateway->describe($key, $context),
                array_filter($this->openKeys(), fn(string $key): bool => $gateway->permits($key, $context, write: false)),
            )),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
