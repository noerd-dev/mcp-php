# AGENTS.md — noerd/mcp-php

Contributor notes for humans and AI agents working on the MCP module. The rules for building WITH
noerd come from the `noerd/framework` Boost guideline and skills; the module-specific rules are in
`resources/boost/guidelines/core.blade.php`, rendered into the host project's agent files by
`php artisan boost:update`.

## What this module is

The MCP layer of every noerd application: it serves ONE endpoint, `/mcp`, behind Passport OAuth for
noerd users — the generic tools of every resource that opens the MCP channel plus the tools
modules register (`McpServerRegistryService`) —, logs every access (`mcp_requests`) and shows every
person their connected assistants. Modules depend on it and ship only their server and tools; it
never knows a business module.

## Layout

- `src/Helpers/McpRoutes.php` — the route chain; `src/Data/` — server definition, toolset
- `src/Http/Middleware/` — the endpoint: `EnsureMcpEnabled`, `AuthenticateMcpUser`, `LogMcpRequest`, `ActAsNoerdUser`; the consent:
  `PrepareMcpConsent`, `LoadConsentAsPage`
- `src/Services/` — `McpToolsService` (which tools a person gets), `McpTenantsService` (which tenant a call acts in),
  `McpServerRegistryService` and `McpServerAccessService` (the servers of the modules), `McpRequestLoggerService`,
  `McpConnectorsService`, `McpChannelCallsService` (what `noerd:channels` lists), `FullMcpAccessService`
- `src/Models/` — `McpUser` (Passport view of `NoerdUser`), `McpRequest`
- `src/Tools/Concerns/ActsForNoerdUser.php` — the trait of a module's own tools; `ActsOnChannel.php` — the call of every
  generic tool (`respond()`: tenant, limit, refusals)
- `src/Resources/`, `src/Settings/` — the tools of records and settings
- `src/Tools/CustomPages/`, `src/Tools/Dialogs/` — the tools of custom pages and standalone dialogs (never in
  `src/CustomPages/` or `src/Dialogs/`: the core discovers those folders and refuses other classes there)
- `src/Lint/DuplicateToolNamesLinter.php` — registered with the core's `LinterRegistryService`, so `noerd:lint`
  reports two tools of one name
- The pages: the access log and the custom page `src/CustomPages/McpConnectors.php`
  (`access: profile`) as `Route::noerd()` lines (no controller), with pages in
  `resources/js/pages/` (registered by `resources/js/noerd-module.ts`), routes in
  `routes/noerd-mcp-routes.php`
- `src/Resources/McpRequestResource.php` — the
  read-only, admin-only resource the access log screens read
- `app-configs/noerd-mcp/` — list/detail YAML; `config/noerd-mcp.php`; `database/migrations/`
  (the OAuth tables and `mcp_requests`)

## Working on the module

- Tests bind `Noerd\Mcp\Tests\TestCase` (the core's `ModuleTestCase`: Testbench, sqlite in memory) and use the
  `zz-echo` fixture server: `vendor/bin/pest`, inside a host `php artisan test --compact app-modules/mcp/tests`
- Format with the module's `pint.json`: `vendor/bin/pint --dirty` from the package root
- Keep the module free of business modules (`ModuleBoundaryTest`)
- When a feature changes: update `resources/lang/{de,es,fr}.json`, the tests, `README.md` and the guideline
- Releasing: the tag is the version (`composer.json` has no `"version"` field); date the entry in `CHANGELOG.md`
