<?php

declare(strict_types=1);

use Noerd\Mcp\Tests\TestCase;

uses(TestCase::class);

it('translates every text into the shipped languages', function (): void {
    assertTranslationsComplete(dirname(__DIR__, 2));
});
