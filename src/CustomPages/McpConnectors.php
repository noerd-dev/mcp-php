<?php

declare(strict_types=1);

namespace Noerd\Mcp\CustomPages;

use Illuminate\Database\Eloquent\Model;
use Noerd\CustomPages\Attributes\Tool;
use Noerd\CustomPages\CustomPage;
use Noerd\Helpers\FormatHelper;
use Noerd\Mcp\Enums\McpAccessLevel;
use Noerd\Mcp\Helpers\McpRoutes;
use Noerd\Mcp\Services\McpConnectorsService;
use Noerd\Mcp\Services\McpServerAccessService;
use Noerd\Mcp\Services\McpToolsService;
use Noerd\Resources\Attributes\Input;

/**
 * "My MCP Connectors": it only ever reads and revokes the tokens of the signed-in person.
 */
final class McpConnectors extends CustomPage
{
    public function __construct(
        private readonly McpConnectorsService $mcpConnectorsService,
        private readonly McpServerAccessService $mcpServerAccessService,
        private readonly McpToolsService $mcpToolsService,
    ) {}

    public function props(?Model $record, array $query = []): array
    {
        $access = $this->mcpToolsService->accessLevel();

        return [
            'url' => McpRoutes::url(),
            'access' => $access->value,
            'modules' => $access === McpAccessLevel::None ? [] : $this->mcpServerAccessService->modules(),
            'connectors' => array_map(fn(array $connector): array => [
                'clientId' => (string) $connector['client_id'],
                'name' => (string) $connector['name'],
                'lastUsedAt' => $connector['last_used_at'] ? FormatHelper::dateTime($connector['last_used_at']) : null,
            ], $this->mcpConnectorsService->forUser($this->userId())),
        ];
    }

    #[Tool('Revokes every token of one connected client of the person; it has to ask for consent again.', confirm: 'Disconnect this client? It has to ask for your consent again.', destructive: true, message: 'Disconnected')]
    public function disconnect(#[Input('The id of the OAuth client.', max: 100)] string $clientId): void
    {
        $this->mcpConnectorsService->disconnect($this->userId(), $clientId);
    }

    private function userId(): int
    {
        return (int) $this->user()?->getKey();
    }
}
