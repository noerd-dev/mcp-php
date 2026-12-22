<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\NoteSteps\Actions;

use Noerd\Mcp\Tests\Fixtures\ZzMcpNoteResource;
use Noerd\Resources\Action;
use Noerd\Resources\Operation;

final class CountZzMcpNotes extends Action
{
    protected string $resource = ZzMcpNoteResource::class;

    protected Operation $permission = Operation::List;

    protected bool $destructive = true;

    public function description(): string
    {
        return 'Wipes the notes.';
    }

    public function handle(): void {}
}
