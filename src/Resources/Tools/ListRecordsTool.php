<?php

declare(strict_types=1);

namespace Noerd\Mcp\Resources\Tools;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Noerd\Mcp\Resources\RunsResourceGateway;
use Noerd\Resources\ResourceContext;
use Noerd\Resources\ResourceGateway;
use Noerd\Resources\ResourceListResolver;
use Throwable;

#[IsReadOnly]
class ListRecordsTool extends Tool
{
    use RunsResourceGateway;

    /** @var array<int, array<string, array{title: string, search: list<string>, columns: list<string>|null}>> */
    private array $views = [];

    public function __construct(string $resourceKey)
    {
        $this->resource = $resourceKey;
        $this->name = 'list_' . $this->resource()->plural();
    }

    public function description(): string
    {
        $resource = $this->resource();
        $views = $this->listViews();
        $default = $views[ResourceListResolver::DEFAULT_VIEW] ?? null;
        $search = $default['search'] ?? $resource->defaultSearchColumns();

        $text = 'Lists the ' . $resource->label() . ' records of the company, one page at a time (`page`). '
            . ($search !== [] ? '`search` looks in ' . implode(', ', $search) . '. ' : '')
            . (($default['columns'] ?? null) !== null ? 'A row answers id, ' . implode(', ', $default['columns']) . '. ' : '');

        $others = array_diff_key($views, [ResourceListResolver::DEFAULT_VIEW => true]);

        if ($others !== []) {
            $text .= '`view` uses another list instead: ' . implode('; ', array_map(
                fn(string $key, array $view): string => $key . ' (' . $view['title'] . ': `search` looks in ' . (implode(', ', $view['search']) ?: 'nothing')
                    . ($view['columns'] !== null ? ', a row answers id, ' . implode(', ', $view['columns']) : '') . ')',
                array_keys($others),
                $others,
            )) . '. ';
        }

        $sort = $this->offered(fn(ResourceGateway $gateway, ResourceContext $context): array => $gateway->sortColumns($this->resource, $context));

        return mb_trim($text
            . ($sort !== [] ? '`sort` by ' . implode(', ', $sort) . '. ' : '')
            . $resource->about());
    }

    public function handle(Request $request): Response
    {
        return $this->perform(fn(ResourceGateway $gateway, ResourceContext $context): array => $gateway->listValues(
            $this->resource,
            $context,
            $request->all(),
        ));
    }

    public function schema(JsonSchema $schema): array
    {
        $filters = [];
        foreach ($this->offered(fn(ResourceGateway $gateway, ResourceContext $context): array => $gateway->listFilters($this->resource, $context)) as $filter) {
            $filters[$filter->name] = $filter->schema($schema, false);
        }

        $views = array_keys($this->listViews());
        $columns = array_keys($this->offered(fn(ResourceGateway $gateway, ResourceContext $context): array => $gateway->columnFilters($this->resource, $context)));

        return [
            'search' => $schema->string()->description('Optional search text.'),
            ...(count($views) > 1 ? ['view' => $schema->string()->enum($views)->description('Optional: the list to use (default: ' . ResourceListResolver::DEFAULT_VIEW . ').')] : []),
            'sort' => $schema->string()->description('A column to sort by.'),
            'direction' => $schema->string()->enum(['asc', 'desc']),
            'page' => $schema->integer()->description('The page, from 1.'),
            'per_page' => $schema->integer()->description('Records per page (default ' . ResourceGateway::DEFAULT_PER_PAGE . ', at most ' . (int) config('noerd.resources.channels.mcp.max_per_page', 50) . ').'),
            'column_filters' => $schema->object()->description('Optional: column => filter expression, e.g. "Ada", "=Ada", "!=5", ">= 2026-01-01", "=" (empty), true.'
                . ($columns !== [] ? ' Columns: ' . implode(', ', $columns) . (count($views) > 1 ? '; another `view` filters by the columns it answers.' : '.') : '')),
            ...($filters !== [] ? ['filters' => $schema->object($filters)->description('Optional filters.')] : []),
        ];
    }

    /**
     * Empty outside a call, so describing the tool never fails.
     *
     * @template TItems of array
     *
     * @param  Closure(ResourceGateway, ResourceContext): TItems  $read
     * @return TItems|array{}
     */
    private function offered(Closure $read): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        try {
            return $read(app(ResourceGateway::class), $this->context($tenantId));
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }
    }

    /**
     * Empty outside a call, so describing the tool never fails.
     *
     * @return array<string, array{title: string, search: list<string>, columns: list<string>|null}>
     */
    private function listViews(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        if (isset($this->views[$tenantId])) {
            return $this->views[$tenantId];
        }

        try {
            return $this->views[$tenantId] = app(ResourceGateway::class)->listViews($this->resource, $this->context($tenantId));
        } catch (Throwable $exception) {
            report($exception);

            return $this->views[$tenantId] = [];
        }
    }
}
