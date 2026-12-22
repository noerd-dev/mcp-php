<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Noerd\Resources\ModelResource;

final class ZzUuidNoteResource extends ModelResource
{
    protected string|false|null $listYaml = 'zzmcp::zz-uuid-notes-list';

    protected string|false|null $detailYaml = 'zzmcp::zz-uuid-note-detail';

    public static function model(): string
    {
        return ZzUuidNote::class;
    }
}
