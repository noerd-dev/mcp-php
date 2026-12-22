<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\CustomDesk\CustomPages;

use Noerd\CustomPages\Attributes\Tool;
use Noerd\CustomPages\CustomPage;
use Noerd\Resources\Attributes\Input;
use Noerd\Resources\Download;
use Noerd\Uploads\TemporaryUpload;

final class ZzDesk extends CustomPage
{
    protected ?string $yaml = 'zzmcp::zz-desk';

    #[Tool('Answers the word it is given.', readOnly: true)]
    public function echo(#[Input('The word to answer.')] string $word): array
    {
        return ['word' => $word];
    }

    #[Tool('Stamps a note in capitals.', confirm: true, requires: 'zz_desk_write')]
    public function stamp(#[Input('The note.', max: 50)] string $note): array
    {
        return ['stamped' => mb_strtoupper($note)];
    }

    #[Tool('Copies a text file.', requires: 'zz_desk_write')]
    public function copy(#[Input('The file.', accept: ['txt'])] TemporaryUpload $file): Download
    {
        return Download::of('copy.txt', mb_strtoupper($file->getContent()));
    }

    #[Tool('Only on the screen.', readOnly: true, channels: ['screen'])]
    public function preview(): array
    {
        return [];
    }
}
