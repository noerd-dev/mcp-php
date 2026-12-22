<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Server\Tool;
use Noerd\Helpers\AccessHelper;
use Noerd\Helpers\StaticConfigHelper;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Mcp\Settings\SettingsTools;
use Noerd\Mcp\Settings\Tools\DescribeSettingsTool;
use Noerd\Mcp\Settings\Tools\GetSettingsTool;
use Noerd\Mcp\Settings\Tools\UpdateSettingsTool;
use Noerd\Mcp\Tests\Fixtures\ZzSettingsServer;
use Noerd\Mcp\Tests\TestCase;
use Noerd\Models\NoerdSettings;
use Noerd\Resources\ResourceContext;
use Noerd\Settings\Settings;
use Noerd\Settings\SettingsRegistry;

uses(TestCase::class, RefreshDatabase::class);

class ZzMcpSettings extends Settings
{
    protected ?string $yaml = 'zzmcpset::zz-mcp-settings';

    public function model(): string
    {
        return NoerdSettings::class;
    }

    public function rules(): array
    {
        return ['currency' => ['nullable', 'string', 'size:3']];
    }

    public function save(array $values): void
    {
        $values['currency'] = mb_strtoupper((string) $values['currency']);

        parent::save($values);
    }

    public function layout(): array
    {
        return [
            'title' => 'Zz Settings',
            'description' => 'How the company counts',
            'fields' => [
                ['field' => 'currency', 'label' => 'Currency', 'type' => 'text', 'required' => true, 'helpText' => 'Three letters'],
                ['type' => 'block', 'fields' => [
                    ['field' => 'locale', 'label' => 'Locale', 'type' => 'text', 'readOnly' => true],
                ]],
            ],
        ];
    }
}

/**
 * @param  list<string>  $channels
 */
function zzSettingsChannels(array $channels): void
{
    writeScreenYaml('zzmcpset::zz-mcp-settings', ['channels' => $channels], 'settings');
    StaticConfigHelper::flushRuntimeCaches();
}

beforeEach(function (): void {
    $user = actingAsNoerdUserForApp('ZZMCPSET');
    $this->tenantId = (int) $user->selected_tenant_id;

    zzSettingsChannels(['screen', 'mcp']);
    app(SettingsRegistry::class)->register('zz-mcp', ZzMcpSettings::class);
});

afterEach(function (): void {
    File::deleteDirectory(appConfigsPath('zzmcpset'));
    StaticConfigHelper::flushRuntimeCaches();
});

it('offers the settings tools in the catalog of the endpoint', function (): void {
    $names = array_map(fn(Tool $tool): string => $tool->name(), app(McpToolsService::class)->forUser()->catalog);

    expect($names)->toContain('describe_settings', 'get_settings', 'update_settings');
});

it('describes only the settings that open MCP, with the fields of their form', function (): void {
    ZzSettingsServer::tool(DescribeSettingsTool::class)
        ->assertOk()
        ->assertSee([
            '"key":"zz-mcp"', '"title":"Zz Settings"', '"description":"How the company counts"',
            '{"name":"currency","label":"Currency","type":"text","description":"Three letters","required":true}', '"can_update":true',
            '"name":"locale"', '"read_only":true',
        ]);

    zzSettingsChannels(['screen', 'agent']);

    ZzSettingsServer::tool(DescribeSettingsTool::class)->assertOk()->assertDontSee('zz-mcp');
    ZzSettingsServer::tool(GetSettingsTool::class, ['key' => 'zz-mcp'])->assertHasErrors();
});

it('reads and changes the settings as their class stores them', function (): void {
    NoerdSettings::updateForTenant(['currency' => 'CHF'], $this->tenantId);

    ZzSettingsServer::tool(GetSettingsTool::class, ['key' => 'zz-mcp'])->assertOk()->assertSee('"currency":"CHF"');

    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-mcp', 'values' => ['currency' => 'usd']])
        ->assertOk()
        ->assertSee('"currency":"USD"');

    expect(NoerdSettings::forTenant($this->tenantId)->currency)->toBe('USD');
});

it('answers a refused change as an error and writes nothing', function (): void {
    NoerdSettings::updateForTenant(['currency' => 'CHF', 'locale' => 'de-DE'], $this->tenantId);

    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-mcp', 'values' => ['currency' => 'EURO']])->assertHasErrors(['currency']);
    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-mcp', 'values' => ['currency' => '']])->assertHasErrors(['currency']);
    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-mcp', 'values' => ['locale' => 'en-US']])->assertHasErrors(['read-only']);
    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-mcp', 'values' => ['detail_theme' => 'numbered']])->assertHasErrors(['detail_theme']);
    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-unknown', 'values' => ['currency' => 'USD']])->assertHasErrors();

    Gate::define(AccessHelper::OBJECT_WRITE_GATE, fn(): bool => false);
    ZzSettingsServer::tool(UpdateSettingsTool::class, ['key' => 'zz-mcp', 'values' => ['currency' => 'USD']])->assertHasErrors();

    $row = NoerdSettings::forTenant($this->tenantId);

    expect($row->currency)->toBe('CHF')
        ->and($row->locale)->toBe('de-DE')
        ->and($row->detail_theme)->not->toBe('numbered');
});

it('serves an agent only the settings that open its channel and were named for it', function (): void {
    $settingsTools = app(SettingsTools::class);

    expect($settingsTools->for(['zz-mcp'], ResourceContext::AGENT, $this->tenantId))->toBe([]);

    zzSettingsChannels(['screen', 'agent']);

    expect($settingsTools->for([], ResourceContext::AGENT, $this->tenantId))->toBe([])
        ->and(array_map(fn(Tool $tool): string => $tool->name(), $settingsTools->for(['zz-mcp'], ResourceContext::AGENT, $this->tenantId)))->toBe(['describe_settings', 'get_settings', 'update_settings']);
});
