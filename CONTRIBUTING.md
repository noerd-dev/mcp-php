# Contributing to noerd/mcp-php

Thank you for helping. The rules of the code base stand in [`AGENTS.md`](AGENTS.md); this page is
the short way in.

## Set up

Work on the package on its own:

```bash
git clone https://github.com/noerd-dev/mcp-php.git
cd mcp-php
composer install
```

Or inside a project that runs `noerd/framework`, as a git submodule with a Composer path repository:

```bash
git submodule add https://github.com/noerd-dev/mcp-php.git app-modules/mcp
composer config repositories.noerd-mcp '{"type": "path", "url": "app-modules/mcp", "options": {"symlink": true}}'
composer require noerd/mcp-php:@dev
php artisan noerd:install-mcp
```

## Tests and style

Run them from the package root:

```bash
vendor/bin/pest          # Orchestra Testbench, sqlite in memory
vendor/bin/pint --dirty  # Pint, fix the changed files
```

Inside a host project the suite runs with `php artisan test --compact app-modules/mcp/tests`, once the
host maps `Noerd\Mcp\Tests\` in its own `autoload-dev`.

Every change comes with a test. The tests use the made-up `zz-echo` module of
`tests/Concerns/InteractsWithMcpFixtures` — never a business module (`ModuleBoundaryTest`).

## Pull requests

- Never push to `main`. Create a feature branch, push it and open a pull request against `main`;
  it is squash-merged once the tests are green.
- A commit message is one concise sentence describing the change.
- Do not change the dependencies in `composer.json` without agreeing on it first in an issue.
- A change users notice is listed in [`CHANGELOG.md`](CHANGELOG.md) under "Unreleased".

## Documentation

`README.md` and the Boost guideline (`resources/boost/guidelines/`) describe the current state only:
no upgrade guides, no version history. A changed feature changes them in the same pull request.

## Security

Never report a vulnerability in a public issue. Follow [`SECURITY.md`](SECURITY.md).
