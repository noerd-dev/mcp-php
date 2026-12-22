<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Noerd\Mcp\Tests\TestCase;

uses(TestCase::class);

it('renders the Boost guideline through Blade', function (): void {
    $rendered = Blade::render(File::get(dirname(__DIR__, 2) . '/resources/boost/guidelines/core.blade.php'));

    expect($rendered)->toContain('## Noerd MCP Module')
        ->not->toContain('@verbatim');
});
