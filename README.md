# noerd/mcp-php

The MCP endpoint of [noerd](https://noerd.dev) applications. A person connects their assistant, such as Claude or ChatGPT, and
works in the application by conversation: "Which employees are on leave next week?"

- **One address, `/mcp`,** for every module, with a sign-in through OAuth ([Laravel Passport](https://laravel.com/docs/passport)).
- **No code for records.** A list, form, dialog, settings page or custom page becomes tools with one line in its YAML.
- **The rights of the person.** The assistant acts as the person who connected it, under the same rules as the screens.
- **An access log** for administrators, and a page on which every person sees and disconnects their assistants.

The full guide is [MCP](https://noerd.dev/docs/mcp).

## Requirements

- PHP 8.5 and Laravel 13
- An installed `noerd/framework` (`php artisan noerd:install`) with `@noerd/react`
- A public HTTPS address for a hosted assistant

The package owns Passport for the whole installation: the token lifetimes, the guard and the consent page. Do not install it in an
application that runs Passport for its own API.

## Installation

```bash
composer require noerd/mcp-php
php artisan noerd:install-mcp
```

Accept the migration and the frontend build when the command asks: the page on which a person allows an assistant comes with the
package. The command also creates the Passport keys, so do not run `passport:install`. It publishes `config/noerd-mcp.php` and adds
**MCP Access Log** to the setup and **My MCP Connectors** to the profile.

On a server:

- Keep `storage/oauth-private.key` and `storage/oauth-public.key` in the shared storage of the deployment, or set
  `PASSPORT_PRIVATE_KEY` and `PASSPORT_PUBLIC_KEY`. New keys end every connection.
- Schedule the cleanup of the access log and of expired tokens:

  ```php
  // routes/console.php
  Schedule::command('noerd-mcp:prune-requests')->daily();
  Schedule::command('passport:purge')->daily();
  ```

After an update of the package run `php artisan noerd:update-mcp` (part of `noerd:update-all`).

## Connecting an assistant

1. Add `https://your-app.example/mcp` as a connector (in Claude: Settings → Connectors).
2. Sign in to the application and allow the access.

Every person finds the address and their connected assistants under **My MCP Connectors** in their profile. A connection
ends when the person changes their password, loses their last membership or has not signed in to the application for 30 days
(`oauth.max_days_since_sign_in`). With a single sign-on, remove a person who leaves from the tenant to end it at once.

Claude and ChatGPT may connect from the start. Another assistant needs the domain of its redirect address in `oauth.redirect_domains` of
`config/noerd-mcp.php`.

## Opening a screen

`mcp` in the `channels:` of a YAML opens it:

```yaml
# app-configs/hr/lists/employees-list.yml
apps:
  - HR
channels:
  - screen
  - mcp
```

| Open | Tools |
|---|---|
| a list or a form | `describe_employees` |
| a list | `list_employees` |
| a form | `get_employee`, `create_employee`, `update_employee`, `delete_employee`, and where they apply `list_employee_options` and `preview_employee` |
| an action, dialog or lookup a screen names | its own name, such as `review_absence` |
| a settings page | `describe_settings`, `get_settings`, `update_settings` |
| a custom page | `{page}_{method}` for each of its `#[Tool]` methods |

The assistant finds them with `search_tools` and runs them with `execute_tools`. `php artisan noerd:channels --channel=mcp -v` lists them
all, with `--user=` those of one person.

## Tenants

A call acts in the tenant the person has selected in the application. In an installation with several tenants the assistant also gets
`list_tenants` and `switch_tenant`; after a switch the application follows on its next page. MCP reaches only the tenants a person is a
member of, for a super admin too. A record that was created or changed is answered with its `company`.

## Permissions and the access log

A call needs the same permission as the screen. A permissions module can narrow MCP per person to reading or close it, by binding
`Noerd\Mcp\Contracts\McpAccess`.

The **MCP Access Log** shows administrators who ran which tool with which assistant, with arguments, result and duration. Passwords, tokens
and other secrets are stored as `[redacted]`.

## Tools of your own

What a person could do too is an action or a dialog of a screen. A tool only an assistant needs is a
[Laravel MCP](https://laravel.com/docs/mcp) tool with the trait `ActsForNoerdUser`, which knows the tenant and the permissions:

```php
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Noerd\Mcp\Tools\Concerns\ActsForNoerdUser;

#[IsReadOnly]
class CountCustomersTool extends Tool
{
    use ActsForNoerdUser;

    protected string $name = 'count_customers';

    protected string $description = 'Counts the customers of the company.';

    public function handle(Request $request): Response
    {
        return $this->mayRead(Customer::class)
            ? $this->answer(['customers' => Customer::query()->count()])
            : $this->forbidden();
    }
}
```

A server of the module holds its tools and tells the assistant how to use them:

```php
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;

#[Instructions('Manages the customers of the company.')]
class SalesServer extends Server
{
    protected array $tools = [CountCustomersTool::class];
}
```

The service provider of the module registers it. `/mcp` then offers its tools to everybody who may use the app:

```php
use Noerd\Mcp\Services\McpServerRegistryService;

app(McpServerRegistryService::class)->register(
    key: 'sales',
    serverClass: SalesServer::class,
    apps: 'SALES',
    label: 'Sales',
    description: 'Finds and changes the customers of the company.',
);
```

## Configuration

`config/noerd-mcp.php` holds the size and retention of the access log, the lifetime of the tokens and connections and the limits per minute. An update never
overwrites it. How many calls a person may make per minute is `resources.channels.mcp.rate_limit` of `config/noerd.php`.

`NOERD_MCP_ENABLED=false` switches MCP off on a server: the endpoint, the sign-in and the pages answer 404, and what was stored stays.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Report a vulnerability as described in [SECURITY.md](SECURITY.md), never in a public issue.

## License

[MIT](LICENSE)
