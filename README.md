# roundcube-mcp

[![CI](https://github.com/timlaing/roundcube-mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/timlaing/roundcube-mcp/actions/workflows/ci.yml)
[![Quality Gate](https://sonarcloud.io/api/project_badges/measure?project=timlaing_roundcube-mcp&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=timlaing_roundcube-mcp)
[![Docs](https://github.com/timlaing/roundcube-mcp/actions/workflows/docs.yml/badge.svg)](https://timlaing.github.io/roundcube-mcp/)

An open-source [MCP](https://modelcontextprotocol.io/) server plugin for
[Roundcube](https://roundcube.net/) webmail. AI clients connect over Streamable
HTTP with OAuth 2.0 (authorization code + S256 PKCE), and all access is governed
by explicit per-app consent, scopes, folder exclusions and revocation. No extra
daemon, database or AI service is required.

## Supported versions

| Item      | Support                                                              |
| --------- | -------------------------------------------------------------------- |
| Roundcube | 1.6.11 and 1.6.22 (1.6 LTS)                                          |
| PHP       | 8.2+ (verified on 8.5.4; static analysis on 8.2)                     |
| Databases | MySQL/MariaDB, SQLite, PostgreSQL                                    |
| Clients   | Codex and any standard MCP Streamable HTTP client with OAuth support |

## Capabilities

- **36 MCP tools** covering mail read/search/threads, attachments, drafts,
  reply/forward, controlled sending, message/folder management, personal
  contacts, native calendar events and additional address-book lookup
  (see the [tool reference](docs/tools.md)).
- **OAuth 2.0 + PKCE**, CSRF-protected consent, public PKCE client registration,
  token refresh/rotation/revocation and discovery metadata.
- **OAuth consent grants backend access** using the authenticated Roundcube
  session, encrypted per user/client with libsodium; no secondary enrollment and
  no browser cookie scraping. IMAP reads use PEEK and do not alter Seen flags.
- **Folder isolation**: hidden folders are filtered before every backend call;
  allowed folders are explicitly selected per app.
- **Safe defaults**: disabled on install; writes and sending available by
  default at the admin layer but require explicit per-app consent; per-user
  hourly send cap.
- **Native Roundcube settings** for connected apps, revocation and
  metadata-only activity.

## Installation

Install via Composer or the release ZIP:

```sh
composer require timlaing/roundcube-mcp
```

Or download `roundcube-mcp-vX.Y.Z.zip`, `SHA256SUMS` and the CycloneDX SBOM from
[GitHub Releases](https://github.com/timlaing/roundcube-mcp/releases), verify the
checksum, and extract the `roundcube_mcp/` directory into your Roundcube
`plugins/` directory.

Then generate protected key material, configure `config.inc.php`, add
`roundcube_mcp` to `$config['plugins']`, and connect your MCP client with OAuth
browser login and consent. On Apache with
`mod_php`, enable `CGIPassAuth On` so bearer tokens reach PHP.

See [Installation](docs/installation.md) and [Configuration](docs/configuration.md)
for the full procedure, key permissions and reverse-proxy notes.

## Documentation

- [Documentation site](https://timlaing.github.io/roundcube-mcp/)
- [Installation](docs/installation.md) · [Configuration](docs/configuration.md) · [Tool reference](docs/tools.md)
- [Clients](docs/clients/codex.md) · [Security](docs/security.md) · [Privacy](docs/privacy.md)
- [Troubleshooting](docs/troubleshooting.md) · [Upgrading](docs/upgrading.md) · [Release notes](docs/release-notes.md)

## Licence

MIT for this plugin's own code; see [LICENSE](LICENSE) and
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Roundcube itself is licensed
separately by its own project.
