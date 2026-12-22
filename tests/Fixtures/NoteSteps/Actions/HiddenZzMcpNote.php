<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\NoteSteps\Actions;

use Noerd\Mcp\Tests\Fixtures\ZzMcpNote;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNoteResource;
use Noerd\Resources\Action;

final class HiddenZzMcpNote extends Action
{
    protected string $resource = ZzMcpNoteResource::class;

    public function description(): string
    {
        return 'No screen offers it.';
    }

    public function handle(ZzMcpNote $note): void {}
}
