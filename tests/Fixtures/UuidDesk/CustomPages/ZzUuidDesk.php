<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures\UuidDesk\CustomPages;

use Noerd\CustomPages\Attributes\Tool;
use Noerd\CustomPages\CustomPage;
use Noerd\Mcp\Tests\Fixtures\ZzUuidNote;
use Noerd\Mcp\Tests\Fixtures\ZzUuidNoteResource;

final class ZzUuidDesk extends CustomPage
{
    protected ?string $resource = ZzUuidNoteResource::class;

    protected ?string $yaml = 'zzmcp::zz-desk';

    #[Tool('Reads the title.', readOnly: true)]
    public function title(ZzUuidNote $note): array
    {
        return ['title' => $note->title];
    }
}
