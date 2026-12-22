@verbatim
## Noerd MCP Module

The MCP endpoint of noerd/framework applications (Composer package `noerd/mcp-php`, namespace `Noerd\Mcp`).
It is a SUPPORT module: no tenant app, no navigation of its own (its
admin pages hang in the setup navigation). It integrates `laravel/mcp` and `laravel/passport` for
every module — a module ships only its tools. The framework rules come from the `noerd/framework`
guideline — this block only adds what is specific.

### One endpoint: `/mcp`

- The installation has ONE MCP endpoint, `/mcp` (`Servers\NoerdMcpServer`, route `noerd-mcp.endpoint`,
  built ONLY by `Helpers\McpRoutes::endpoint()`): `AuthenticateMcpUser` (Passport token of the scope
  `mcp:use` on the `noerd-mcp` guard, 401 JSON without one) → `LogMcpRequest` → `ActAsNoerdUser` (the token's user
  becomes the noerd user, in their language; refused without any membership). A host registers NOTHING — no `routes/ai.php`, no `api` guard, no
  `OAuthenticatable` user class, no consent view
- `Services\McpToolsService::forUser()` is the ONE home of "which tools does MCP offer the signed-in
  person" (a `Data\McpToolset`: direct tools, catalog, instructions per module): the generic
  tools of every resource that opens the MCP channel (catalog) plus the tools of every registered
  module whose app the person may use. Tool names are unique across all of them (`search_tools` and `execute_tools` belong to the catalog) — of two
  tools with one name the first stays and the other is reported, and `noerd:lint` names them (`Lint\DuplicateToolNamesLinter`). There is no assistant inside
  the application — a person reaches these tools only with their own MCP client. The same record
  tools serve agents inside the application: `ResourceTools::for($types, ResourceContext::AGENT,
  $tenantId)` builds them for the `agent` channel (`onChannel()` of `RunsResourceGateway`: the one
  tenant of the agent's run, no session, the channel's own limit). An
  account that never signs in (an agent user) is refused by the endpoint (`ActAsNoerdUser`)
- ONE TENANT AT A TIME, THE PERSON'S: `Services\McpTenantsService` is the ONE home of "which tenant
  does a call act in" — `current()`: the tenant selected in the application while it is a
  membership (the core keeps one selected for every member), else the only membership; a super admin
  who works in a tenant they are no member of and has several memberships is refused (`require()`)
  and told to use `switch_tenant`. No tool takes a `tenant_id`. While the screens show tenants (`Noerd\Helpers\Tenancy::multiple()`), `list_tenants` (a direct tool) lists the
  person's companies and marks the current one; `switch_tenant` (a direct tool, `switchTo()`)
  stores another membership as the person's selection — the screens follow on their next page.
  The tenant is read once per HTTP request (`pin()`, `ActAsNoerdUser`): its tools and every call of a
  batch act in it, a switch counts from the next request on. MCP reaches MEMBERSHIPS only
  (`$user->tenants()`) — a super admin does NOT reach every tenant over MCP.
  `McpTenantsService::run()` runs ONE call in its tenant (`TenantContextService`, restored). A
  created or changed record answers its `company`. Module tools (`ActsForNoerdUser::tenantId()`,
  `McpServerAccessService`) act in the current tenant
- NO APPROVAL LIVES HERE: what MCP offers is decided in code (the `channels:` of a list or detail
  YAML, a module's registration), what a tool then does by the person's permissions — exactly as on a
  screen. The one seam for a permissions module is `Contracts\McpAccess` (`levelFor()` — none,
  read or write; default write, a permissions module binds its own per person), asked by
  `McpToolsService::forUser()` alone — a tool it leaves out cannot be called. Reading only keeps the
  tools marked `#[IsReadOnly]`, so a read tool of a module carries it; `list_tenants` and
  `switch_tenant` always stay. Never add a database switch for it here

### Switching MCP off

- `noerd-mcp.enabled` (env `NOERD_MCP_ENABLED`, default on) decides whether the installation offers
  MCP at all, even with the package installed. Read it ONLY through `Noerd\Mcp\Helpers\McpFeature`.
  Off: every route of the module answers 404 (middleware `EnsureMcpEnabled`, alias
  `noerd-mcp.enabled`) — the endpoint `/mcp`, the OAuth routes of laravel/mcp, Passport's routes, the
  access log and "My MCP Connectors" —, their setup and profile entries carry `showIfFeature:` and
  disappear. The access log and
  the connected clients stay stored. Agents inside the application keep their record tools (the
  `agent` channel is no MCP connection). It is an exception to "no environment variable for a
  project decision", like the editor switches of a permissions module: a server may switch MCP off

### A module's own tools

- A module registers the tools it writes by hand in its provider's `boot()`:
  `app(Noerd\Mcp\Services\McpServerRegistryService::class)->register(key: 'sales', serverClass: SalesServer::class, apps: 'SALES', label: 'Sales', description: '…')`.
  The `Laravel\Mcp\Server` class only HOLDS them (`$tools`, a `ToolSearch::class` catalog,
  `#[Instructions]`) — it is never served on its own; the endpoint merges its tools and appends
  its instructions. `key` is kebab-case and stable; `apps` are the tenant apps that give access
  (one is enough, `Services\McpServerAccessService::available()`); `label` and `description` are English
  translation keys of that module. These tools need nothing from a resource: no `channels()`
- Tools use `Noerd\Mcp\Tools\Concerns\ActsForNoerdUser` (`tenantId()`, `forbidden()`, `mayRead()` /
  `mayCreate()` / `mayWrite()`, `answer()`, `link()`). A tool checks the permission itself, reads
  every record through its model (the `NoerdModel` scope narrows to the current tenant) and answers a refusal as
  `Response::error()`, never as an exception. Logic belongs in a service of the module
- Tests of a module's tools call `Server::tool(Tool::class, [...])` on the module's server class as
  the acting noerd user; a generic record tool is called through `execute_tools` of
  `NoerdMcpServer`. The HTTP chain is this package's business

### Resources as tools (`src/Resources/`)

- The list and the detail YAML of a resource open MCP when their `channels:` name `mcp` (the key
  is mandatory in every YAML);
  `Noerd\Mcp\Resources\ResourceTools::open()` then turns it into tools of the endpoint's catalog —
  only while the `apps:` / `access:` of the screen of the operation allows the person in their current tenant
  (a call in a tenant the rule refuses is refused by the gateway):
  `describe_{plural}` (the schema), `list_{plural}` (its list is open), `get_{key}` (read-only,
  `#[IsReadOnly]`), `list_{key}_options` (what a field with `has_options` may be set to) and `preview_{key}`
  (what the form fills in after a `reactive` field was set; only where the form has such fields),
  `create_/update_/delete_{key}` (its detail is — `Resource::offersOn()`; the schema of create and update holds only the fields a client may write, `ResourceGateway::writableFields()`), one tool per `ResourceAction` (an action writes; `$destructive` or `$confirm` sets its `destructiveHint`) and one read-only
  tool per lookup a screen names (`ResourceLookupTool`, `#[IsReadOnly]`). No module registers them and
  no module server lists them (`for([...])` refuses a resource that does not open MCP). The tools
  are thin: the gateway (channel `mcp`) does tenant, permission, validation and transaction; every
  refusal is a `Response::error()`. A tool acts in the person's current tenant
  (`RunsResourceGateway::perform()` runs the call through `McpTenantsService`). Never
  write a per-module CRUD tool for a resource again. Every
  call counts against `noerd.resources.channels.mcp.rate_limit` (per person and tenant);
  `update_{key}` takes the `version` it read and refuses a stale one.
- `Services\McpChannelCallsService` names the MCP calls for `noerd:channels` of the core: the tool
  names of the resources and the tools beside them (`list_tenants`, `switch_tenant`, settings, module servers — for a
  person from `McpToolsService::forUser()`, acting as them in the tenant).
- An OAuth token opens `/mcp` alone; the core's REST API takes only its membership tokens
  (`noerd:api-token`).
- Tests call a tool instance on a server that offers it directly
  (`tests/Fixtures/ZzRecordServer`, `ResourceToolsTest`), with a made-up resource.
  `ResourceChannelParityTest` proves that the same payload yields the same record or the same refusal
  on a screen, over REST and over MCP.

### Settings as tools (`src/Settings/`)

- Settings open MCP in their settings YAML (`channels:` names `mcp`;
  `yaml()` finds the settings YAML of its page by the class name). `Noerd\Mcp\Settings\SettingsTools::open()`
  then adds three generic tools to the endpoint's catalog: `describe_settings` (the open keys the
  person may read, with the fields of their YAML), `get_settings` and `update_settings` (`key`,
  `values` by field name) in the person's current tenant. A field is named like in the YAML
  (`default_country_code`, a key of a JSON column `limits.first`). They read and write ONLY through the `SettingsGateway` (permission,
  the rules of the fields and of the class, transaction — the same refusals as on the page) and write only the non-readonly fields of the YAML; every refusal is a
  `Response::error()`. Never a module tool of its own for settings.
- The same tools serve an agent: `SettingsTools::for($keys, ResourceContext::AGENT, $tenantId)` —
  only the named keys whose YAML names `agent`, in the one tenant of the agent's run. Records and
  settings share `Tools\Concerns\ActsOnChannel` (`onChannel()`, the tenant of a call, the channel's
  limit); `mcp` in a YAML never opens `agent`.
- Tests: `tests/Feature/SettingsToolsTest.php` with made-up settings on `NoerdSettings` and a
  synthetic form (`layout()` overridden), called on `tests/Fixtures/ZzSettingsServer`.

### OAuth (Passport)

- The package OWNS Passport for the installation (token lifetimes, guard, consent page, no device grant, its
  routes closed while MCP is off): a host that runs Passport for its own API does not install it
- Guard `noerd-mcp` (driver `passport`) on the user provider `noerd_mcp_users`
  (`Models\McpUser extends NoerdUser implements OAuthenticatable` — the same `noerd_users` row),
  set at runtime unless the host defines it; `passport.guard` defaults to `noerd` (the consent
  screen runs on the signed-in session); `Passport::authorizationView()` renders the page
  `noerd-mcp/Authorize` in the auth shell — its buttons are native forms, the answer redirects to the client —; a guest on a Passport route is sent to the noerd login and back
  (`url.intended`, a renderable scoped to `passport.*` — the host's guest redirect stays untouched).
  The dynamic client registration (`/oauth/register`) is throttled by `noerd-mcp.oauth.throttle`,
  `/mcp` per token and per IP address (`noerd-mcp.endpoint.*`)
- `/mcp` accepts only tokens of clients whose `provider` is `noerd_mcp_users`, the mark every client gets
  that registers itself (`/oauth/register`): a host with Passport users of its own shares the id space, so
  its tokens and its session cookie are refused (`AuthenticateMcpUser`). The consent of such a client runs on
  the noerd guard and gets the scope `mcp:use` when it names none (`PrepareMcpConsent`) — never a global
  default scope
- A password change ends every connection of the person (`McpConnectorsService::disconnectAll()`), and a
  session from before it gets no consent (`NoerdAuthenticateSession` on the consent routes). So do the loss
  of the last membership and the deletion of the account
- A connection renews itself only while `McpConnectorsService::mayRenew()` allows it (asked by
  `McpRefreshTokenRepositoryService`, bound over Passport's repository; clients of the host are left alone):
  the person has a membership, no sign-in blocker and signed in within `noerd-mcp.oauth.max_days_since_sign_in`
  days (30; null = no limit) by `noerd_logins` — no impersonation, and with the password login off no
  `remember` sign-in. It is how a person blocked only at the single sign-on loses access. A session older
  than that has to sign in again before it gives a consent (`PrepareMcpConsent`)
- The OAuth tables come with this package — never run `passport:install`, which publishes them again. The key pair: `noerd:install-mcp` runs `passport:keys` when there is
  none, `noerd:update-mcp` only reports a missing one (a new pair ends every connection); a deployment keeps `storage/oauth-*.key` in its shared storage or sets
  `PASSPORT_PRIVATE_KEY` / `PASSPORT_PUBLIC_KEY`

### Access log, connectors

- `Models\McpRequest` (`mcp_requests`, no `updated_at`) is written ONLY by
  `Services\McpRequestLoggerService`: every request of an authenticated person — tenant (the one its
  calls ran in, `McpTenantsService::loggedTenant()`; null when the person had none or the calls of one
  request ran in several tenants, so no tenant's admins read another tenant's data), user, OAuth client id + name, JSON-RPC method, tool (a call of `execute_tools` names the tools it was to run), arguments (JSON
  over `noerd-mcp.log.max_argument_bytes` stored as `{_truncated, _preview}`; the value of a
  secret-named key — the core's `SecretNames` — of a write-only field of a resource open on
  MCP and of a `type: password` field of a dialog or settings form stored as `[redacted]`, at any depth), status
  (`Enums\McpRequestStatus` ok | error — a JSON-RPC error or a tool result with `isError` — |
  refused — 401/403/404), HTTP status, message, duration, IP. Notifications and pings are skipped;
  a logging failure is reported, never thrown. The arguments carry business data: the log is for
  tenant admins only (no controller: one `Route::noerd()` line of `McpRequestResource` below the
  setup prefix, `->name('noerd-mcp.requests')`, `->except(['create', 'store', 'edit', 'update',
  'destroy', 'changed'])` — a list and the entry to read, no form, `openRecord.as: show`); `noerd-mcp:prune-requests {--days=}` deletes old rows —
  the host schedules it
- "My MCP Connectors" (the custom page `CustomPages\McpConnectors`, YAML `custom/mcp-connectors.yml`
  with `access: profile` and `channels:` screen only, route `noerd-mcp.connectors`,
  `/noerd/profile/mcp-connectors`, every person) is a page of the core's profile area: one `Route::noerd()`
  line, the install/update command adds it to `app-configs/profile/navigation.yml`
  (`ensureProfileNavigation()`), and its page (`noerd-mcp/McpConnectors`) renders the core's
  `ProfilePage` with one `ProfileSection` per block; "Disconnect" is its tool `disconnect`
  (`client_id`). It shows the address of the endpoint to add
  in an assistant (`McpRoutes::url()`), the modules whose tools the person gets
  (`McpServerAccessService::modules()`: the registered servers, then the other apps with open
  records), and the person's connected OAuth
  clients (`Services\McpConnectorsService::forUser()` — live access tokens grouped by client, last use
  from the log); "Disconnect" revokes all their tokens of that client, refresh tokens included
- The admin pages read the log through the resource `mcp_request`
  (`Resources\McpRequestResource`:
  list + get, its YAML `access: admin` — which also selects the setup navigation);
  there is no route that writes, and the resource has no such operation

### Structure

- `src/Servers/` (`NoerdMcpServer`), `src/Services/` (`McpServerRegistryService`,
  `InProcessTransportService`, …), `src/Data/` (`McpServerDefinition`, `McpToolset`),
  `src/Helpers/` (`McpRoutes`), `src/Http/Middleware/`, `src/Models/`, `src/Enums/`, `src/Tools/Concerns/`, `src/Commands/`
- The pages: the access log and "My MCP Connectors" (`src/CustomPages/`) as `Route::noerd()` lines;
  their pages in `resources/js/pages/`
  (`noerd-mcp/McpConnectors`, `noerd-mcp/Authorize`; the access log is drawn from its YAML, registered by
  `resources/js/noerd-module.ts`; no app icon); YAML
  `app-configs/noerd-mcp/{lists,details,custom}/` (resolved through the owner-app fallback; keep the module
  copy and the installed project copy in sync); config `config/noerd-mcp.php` (merged);
  translations `resources/lang/{de,es,fr}.json` (English keys)

### Commands

- `php artisan noerd:install-mcp` — publishes the YAML, offers the migrations, creates the Passport
  keys when missing, adds "MCP Access Log" to the setup navigation and "My MCP Connectors" to the
  profile navigation
- `php artisan noerd:update-mcp` — the same without migrations (picked up by `noerd:update-all`)
- `php artisan noerd-mcp:prune-requests {--days=}` — log retention (default
  `noerd-mcp.log.retention_days`, 90)

### Tests

- Pest tests in `tests/Feature`, bound to `Noerd\Mcp\Tests\TestCase` + `RefreshDatabase`; run with
  `php artisan test --compact app-modules/mcp/tests`
- `tests/Concerns/InteractsWithMcpFixtures`: the made-up `zz-echo` module tools (app `ZZMCP`,
  fixtures `ZzEchoServer`, `ZzEchoTool`, `ZzFailTool`) registered next to the endpoint's route, a throwaway Passport key
  pair, `zzClient()`, `zzActAsMcpUser()` (`Passport::actingAs()` on the `noerd-mcp` guard) and the
  JSON-RPC calls (`zzCallTool()`, `zzRpc()`) — never a business module
@endverbatim
