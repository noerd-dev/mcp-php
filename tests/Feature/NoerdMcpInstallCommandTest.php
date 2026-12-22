<?php

declare(strict_types=1);

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Laravel\Passport\Passport;
use Noerd\Mcp\Commands\NoerdMcpInstallCommand;
use Noerd\Mcp\Tests\TestCase;
use Symfony\Component\Yaml\Yaml;

uses(TestCase::class);

function zzInstallMcp(): void
{
    // The mocked console of $this->artisan() asks what --no-interaction leaves out.
    expect(Artisan::call('noerd:install-mcp', ['--no-interaction' => true]))->toBe(Command::SUCCESS);
}

beforeEach(function (): void {
    $this->keys = sys_get_temp_dir() . '/zz-mcp-keys-' . getmypid();
    File::ensureDirectoryExists($this->keys);
    Passport::loadKeysFrom($this->keys);
    config(['passport.private_key' => null, 'passport.public_key' => null]);

    File::put(appConfigsPath('setup/navigation.yml'), Yaml::dump(['blocks' => [['title' => 'Administration', 'entries' => [['title' => 'Zz', 'route' => 'noerd.setup']]]]], 6));
    File::ensureDirectoryExists(appConfigsPath('profile'));
    File::put(appConfigsPath('profile/navigation.yml'), Yaml::dump(['blocks' => [['title' => 'My Account', 'entries' => [['title' => 'Zz', 'route' => 'noerd.profile']]]]], 6));
    $this->routesIn = fn(string $file): array => array_column(Yaml::parseFile(appConfigsPath($file))['blocks'][0]['entries'], 'route');
});

afterEach(function (): void {
    File::deleteDirectory($this->keys);
    Passport::loadKeysFrom('');
});

it('creates the missing keys and adds its navigation entries once', function (): void {
    zzInstallMcp();
    $private = File::get($this->keys . '/oauth-private.key');

    $this->artisan('noerd:update-mcp', ['--force' => true])->doesntExpectOutputToContain('The Passport keys are missing')->assertSuccessful();

    expect(File::get($this->keys . '/oauth-private.key'))->toBe($private)
        ->and(($this->routesIn)('setup/navigation.yml'))->toBe(['noerd.setup', NoerdMcpInstallCommand::SETUP_ENTRY['route']])
        ->and(($this->routesIn)('profile/navigation.yml'))->toBe(['noerd.profile', NoerdMcpInstallCommand::PROFILE_ENTRY['route']]);
});

it('only reports missing keys on an update, as new ones would end every connection', function (): void {
    $this->artisan('noerd:update-mcp', ['--force' => true])->expectsOutputToContain('The Passport keys are missing')->assertSuccessful();

    expect(File::files($this->keys))->toBe([]);
});

it('creates no keys where the environment gives them', function (): void {
    config(['passport.private_key' => 'given']);

    zzInstallMcp();

    expect(File::files($this->keys))->toBe([]);
});
