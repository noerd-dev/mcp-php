<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\NoteSteps\Lookups;

use Noerd\Mcp\Tests\Fixtures\ZzMcpNote;
use Noerd\Mcp\Tests\Fixtures\ZzMcpNoteResource;
use Noerd\Resources\Lookup;

final class CountZzMcpLetters extends Lookup
{
    protected string $resource = ZzMcpNoteResource::class;

    public function description(): string
    {
        return 'Counts the letters of a note.';
    }

    public function handle(ZzMcpNote $note, int $plus): array
    {
        return ['letters' => mb_strlen($note->title) + $plus];
    }
}
