# roundcube-mcp

[![CI](https://github.com/timlaing/roundcube-mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/timlaing/roundcube-mcp/actions/workflows/ci.yml)
[![Quality Gate](https://sonarcloud.io/api/project_badges/measure?project=timlaing_roundcube-mcp&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=timlaing_roundcube-mcp)
[![Docs](https://github.com/timlaing/roundcube-mcp/actions/workflows/docs.yml/badge.svg)](https://timlaing.github.io/roundcube-mcp/)

An open-source [MCP](https://modelcontextprotocol.io/) server plugin for
[Roundcube](https://roundcube.net/) webmail. AI clients connect over Streamable
HTTP with OAuth 2.0 (authorization code + S256 PKCE), and all access is governed
by explicit per-app consent, scopes, folder exclusions and revocation. No extra
daemon, database or AI service is required.

> **Release candidate.** The plugin is installable and verified against a
> synthetic Ubuntu 26.04.1 / PHP 8.5.4 / Roundcube 1.6.11 environment with both
> SQLite and MySQL 8.4. Do not connect it to a real mailbox until you have
> reviewed the [security and privacy notes](docs/security.md) and completed
> your own staging test. Releases use CalVer `YYYY.MM.N`.

## Verified support

| Item      | Verified                                                                   |
| --------- | -------------------------------------------------------------------------- |
| Roundcube | 1.6.11 (Ubuntu 26.04.1 / PHP 8.5.4), 1.6.22 (synthetic Docker image)       |
| PHP       | 8.5.4; CI runs static analysis on 8.2                                      |
| Databases | SQLite, MySQL 8.4 (PostgreSQL migration included, not yet matrix-verified) |
| Clients   | Standard MCP Streamable HTTP with OAuth; Codex and generic clients         |

## Capabilities

- **26 MCP tools** covering mail read/search/threads, attachments, drafts,
  reply/forward, controlled sending, message/folder management and personal
  contacts (see the [tool reference](docs/tools.md)).
- **OAuth + PKCE**, CSRF-protected consent, public PKCE client registration,
  token refresh/rotation/revocation and discovery metadata.
- **Explicit backend credentials** encrypted with libsodium; no browser cookie
  or webmail password scraping. IMAP reads use PEEK and do not alter Seen flags.
- **Folder isolation**: hidden folders are filtered before every backend call;
  allowed folders are explicitly selected per app.
- **Safe defaults**: disabled on install, read-only when enabled, sending
  separately opt-in with a per-user hourly cap.
- **Native Roundcube settings** for credential enrollment, connected apps,
  revocation and metadata-only activity.

## Quick start

1. Back up your Roundcube configuration and database.
2. Install into `<roundcube>/plugins/roundcube_mcp` and run
   `composer install --no-dev --optimize-autoloader` in the plugin directory.
3. Generate protected key material outside the web root and configure
   `config.inc.php` from `config.inc.php.dist`.
4. Add `roundcube_mcp` to `$config['plugins']`.
5. On Apache with `mod_php`, enable `CGIPassAuth On` for the Roundcube directory
   so `Authorization` headers reach PHP.
6. Register a public PKCE client with
   `scripts/register-oauth-client.php`, enroll a backend credential in Roundcube
   Settings ▸ AI (MCP) access, and connect your client to
   `<public_base_url>/mcp.php?route=mcp`.

See [Installation](docs/installation.md) and [Configuration](docs/configuration.md)
for the full procedure, key permissions and reverse-proxy notes.

## Documentation

- [Documentation site](https://timlaing.github.io/roundcube-mcp/)
- [Installation](docs/installation.md) · [Configuration](docs/configuration.md) · [Tool reference](docs/tools.md)
- [Clients](docs/clients/codex.md) · [Security](docs/security.md) · [Privacy](docs/privacy.md)
- [Verification evidence](docs/development/verification.md) · [Development](docs/development/contributing.md)

## Development and testing

```sh
composer install
scripts/check.sh              # syntax, manifest, PHPStan, PHPCS, PHPUnit
scripts/test-integration.sh   # synthetic Roundcube + IMAP + SMTP sink
```

Local verification of the Ubuntu 26.04.1 / Roundcube 1.6.11 deployment target:

```sh
cd dev/vps && docker compose up -d --build
python3 dev/seed-fixtures.py
python3 dev/vps/flow-test.py
# or with MySQL: docker compose -f compose.yml -f compose.mysql.yml up -d --build
```

Never connect the project to a real mailbox for development or CI; use the
synthetic fixture environments only.

## Licence

MIT for this plugin's own code; see [LICENSE](LICENSE) and
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Roundcube itself is licensed
separately by its own project.
