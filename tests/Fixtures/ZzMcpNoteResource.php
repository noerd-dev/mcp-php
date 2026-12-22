<?php

declare(strict_types=1);

namespace Noerd\Mcp\Tests\Fixtures;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Noerd\Resources\ModelResource;

/**
 * A note titled "Answered" says something once when it is created and when it is deleted.
 */
class ZzMcpNoteResource extends ModelResource
{
    /** @var array<string, Closure> */
    public static array $reactions = [];

    protected string|false|null $detailYaml = 'zzmcp::zz-mcp-note-detail';

    protected string|false|null $listYaml = 'zzmcp::zz-mcp-notes-list';

    public static function model(): string
    {
        return ZzMcpNote::class;
    }

    public function reactions(): array
    {
        return self::$reactions;
    }

    public function performCreate(array $data): Model
    {
        $note = parent::performCreate($data);

        if ($note->title === 'Answered') {
            $this->answer('Zz noted.', $note, lines: [['label' => 'Code', 'value' => 'zz-mcp-1', 'secret' => true]]);
        }

        return $note;
    }

    public function performDelete(Model $record): void
    {
        parent::performDelete($record);

        if ($record->getAttribute('title') === 'Answered') {
            $this->answer('Zz gone.', $record);
        }
    }
}
