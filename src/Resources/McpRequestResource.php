<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Noerd\Mcp\Models\McpRequest;
use Noerd\Resources\Resource;

class McpRequestResource extends Resource
{
    public static function model(): string
    {
        return McpRequest::class;
    }

    public static function contract(): array
    {
        return [
            'label' => 'MCP request',
            'operations' => ['list', 'get'],
            'fields' => [
                'created_at' => ['type' => 'datetime', 'sortable' => true],
                'user_name' => ['type' => 'string'],
                'client_name' => ['type' => 'string', 'sortable' => true],
                'method' => ['type' => 'string', 'sortable' => true],
                'tool' => ['type' => 'string', 'sortable' => true],
                'status' => [
                    'type' => 'enum',
                    'values' => ['ok', 'error', 'refused'],
                    'sortable' => true,
                    'filterable' => true,
                ],
                'status_label' => ['type' => 'string'],
                'duration_ms' => ['type' => 'integer', 'sortable' => true],
                'error' => ['type' => 'string', 'nullable' => true],
                'ip' => ['type' => 'string', 'nullable' => true],
                'arguments_json' => ['type' => 'string', 'nullable' => true],
            ],
        ];
    }

    public function eagerLoads(): array
    {
        return [
            'user',
        ];
    }

    public function order(Builder $query, ?string $sort = null, string $direction = 'asc'): void
    {
        $model = $query->getModel();

        if ($sort !== null && in_array($sort, $this->sortColumns(), true)) {
            $query->orderBy($model->qualifyColumn($sort), $direction === 'desc' ? 'desc' : 'asc')
                ->orderByDesc($model->getQualifiedKeyName());

            return;
        }

        $query->latest($model->getQualifiedKeyName());
    }

    public function currentValue(Model $record, string $field): mixed
    {
        /** @var McpRequest $record */
        return match ($field) {
            'user_name' => $record->user?->name ?? '',
            'status_label' => $record->status?->label() ?? '',
            'arguments_json' => $record->arguments === null
                ? null
                : (string) json_encode($record->arguments, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => parent::currentValue($record, $field),
        };
    }
}
