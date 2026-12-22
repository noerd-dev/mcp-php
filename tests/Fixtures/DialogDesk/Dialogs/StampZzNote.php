<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\DialogDesk\Dialogs;

use Noerd\Resources\Dialog;

final class StampZzNote extends Dialog
{
    protected ?string $yaml = 'zzmcp::stamp-zz-note-dialog';

    protected bool|string $confirm = true;

    public function description(): string
    {
        return 'Stamps a note in capitals.';
    }

    public function handle(string $note): void
    {
        $this->answer(data: ['stamped' => mb_strtoupper($note)]);
    }
}
