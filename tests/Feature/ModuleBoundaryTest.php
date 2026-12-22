<?php

declare(strict_types=1);

use Noerd\Mcp\Tests\TestCase;

uses(TestCase::class);

it('uses only the modules it declares', function (): void {
    assertModuleBoundary(dirname(__DIR__, 2));
});
