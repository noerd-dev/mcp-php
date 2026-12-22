<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\NoteSteps\Dialogs;

use Noerd\Mcp\Tests\Fixtures\ZzMcpNote;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNoteResource;
use Noerd\Resources\Dialog;

final class CloseZzMcpNote extends Dialog
{
    protected string $resource = ZzMcpNoteResource::class;

    protected ?string $yaml = 'zzmcp::close-zz-mcp-note-dialog';

    protected bool|string $confirm = 'Close the note for good?';

    public function description(): string
    {
        return 'Closes a note.';
    }

    public function handle(ZzMcpNote $note, string $reason): void
    {
        $note->update(['title' => $reason]);
        $this->answer('Zz closed.');
        $this->then(self::class, $note);
    }
}
