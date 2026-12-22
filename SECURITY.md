# Security Policy

## Supported versions

noerd/mcp-php is in its `0.x` series. Security fixes are made on the latest minor release only;
update to it before reporting.

| Version | Supported |
|---------|-----------|
| latest `0.x` | yes |
| older | no |

## Reporting a vulnerability

Please do **not** open a public issue for a security problem. Report it privately through
GitHub: open the repository's **Security** tab and choose **Report a vulnerability**. The report
stays visible to the maintainers only.

Include what you can of:

- the affected version (the `composer show noerd/mcp-php` line),
- the tool or route it concerns and the steps to reproduce it,
- what an attacker gains (another tenant's data, a permission they lack, a token of another
  person, …).

You get an answer within a week. Once a fix is released, the advisory is published with credit
to the reporter, unless you ask not to be named.

## Scope

In scope: this package — the endpoint `/mcp`, its OAuth (Passport) setup, the tenant a call acts
in, the resource and settings tools, the access log and "My MCP Connectors". The permissions a tool
asks belong to `noerd/framework`; when you are unsure, report it here.
