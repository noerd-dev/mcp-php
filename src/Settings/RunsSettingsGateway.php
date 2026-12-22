<?php

declare(strict_types=1);

namespace Noerd\Mcp\Settings;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Noerd\Mcp\Tools\Concerns\ActsOnChannel;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceRefusedException;
use Noerd\Settings\Settings;
use Noerd\Settings\SettingsFields;
use Noerd\Settings\SettingsGateway;
use Noerd\Settings\SettingsRegistry;

/**
 * The flow of every settings tool: a SettingsGateway call in the tenant of the call, every refusal answered as an error.
 */
trait RunsSettingsGateway
{
    use ActsOnChannel;

    protected const KEY = 'key';

    /** @var list<string>|null */
    protected ?array $onlyKeys = null;

    /**
     * @param  list<string>  $keys
     */
    public function only(array $keys): static
    {
        $this->onlyKeys = $keys;

        return $this;
    }

    public function title(): string
    {
        return Str::headline($this->name);
    }

    /**
     * @return list<string>
     */
    protected function openKeys(): array
    {
        $open = app(SettingsRegistry::class)->openFor($this->channel);

        return $this->onlyKeys === null ? $open : array_values(array_intersect($open, $this->onlyKeys));
    }

    /**
     * @return array<string, mixed>
     */
    protected function keySchema(JsonSchema $schema): array
    {
        $key = $schema->string()->description('The settings to act on (a key from describe_settings).')->required();

        return [self::KEY => $this->openKeys() === [] ? $key : $key->enum($this->openKeys())];
    }

    /**
     * @param  Closure(SettingsGateway, ResourceContext): array<string, mixed>  $work
     */
    protected function perform(Closure $work): Response
    {
        return $this->respond(fn(ResourceContext $context): array => ['tenant_id' => $context->tenantId, ...$work(app(SettingsGateway::class), $context)]);
    }

    /**
     * @return array{0: string, 1: Settings}
     */
    protected function settingsOf(Request $request): array
    {
        $key = (string) $request->get(self::KEY);

        if (! in_array($key, $this->openKeys(), true)) {
            throw new ResourceRefusedException(__('There are no settings :key — describe_settings lists them.', ['key' => $key]));
        }

        return [$key, app(SettingsRegistry::class)->get($key)];
    }

    /**
     * @return array<string, mixed>
     */
    protected function shown(Settings $settings, array $values): array
    {
        $shown = [];

        foreach (array_keys(SettingsFields::of($settings)->fields) as $name) {
            $shown[$name] = data_get($values, $name);
        }

        return $shown;
    }
}
