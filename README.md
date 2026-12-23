# roundcube-mcp

[![CI](https://github.com/timlaing/roundcube-mcp/actions/workflows/ci.yml/badge.svg)](https://github.com/timlaing/roundcube-mcp/actions/workflows/ci.yml)
[![Quality Gate](https://sonarcloud.io/api/project_badges/measure?project=timlaing_roundcube-mcp&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=timlaing_roundcube-mcp)
[![Docs](https://github.com/timlaing/roundcube-mcp/actions/workflows/docs.yml/badge.svg)](https://timlaing.github.io/roundcube-mcp/)

An open-source [MCP](https://modelcontextprotocol.io/) server plugin for
[Roundcube](https://roundcube.net/) webmail, so AI clients can read and
organize mail on your own server under your own permissions.

> **Pre-release scaffold.** Nothing is installable or usable yet. Releases use CalVer `YYYY.MM.N`.
> The repository is being built issue by issue from the roadmap; see
> [docs/roadmap.md](docs/roadmap.md) and the
> [implementation plan](docs/development/implementation-plan.md).

## Project status

- Early scaffold: the repository, CI, synthetic test environment and plugin
  architecture are validated (roadmap R00-R03); no mail tools exist yet.
- The MCP endpoint (`mcp.php`) is deployed but fails closed until roadmap R04.
- Supported versions below are **targets**, not verified claims.
- No release exists; nothing is published to Packagist.

## Targets (not yet verified)

| Item      | Target                                                           |
| --------- | ---------------------------------------------------------------- |
| Roundcube | 1.6 and 1.7                                                      |
| PHP       | 8.2 or higher where supported                                    |
| Databases | MySQL/MariaDB, PostgreSQL, SQLite                                |
| Clients   | Codex (primary), generic MCP clients such as OpenCode and Claude |

## Planned capabilities

Every capability below is planned work tracked on the
[roadmap](docs/roadmap.md); none is implemented in the scaffold.

| Capability                                                   | Roadmap            |
| ------------------------------------------------------------ | ------------------ |
| Install once into Roundcube, no extra daemon                 | R03, R04, R05, R12 |
| Connect an AI client over Streamable HTTP with OAuth + PKCE  | R04-R06            |
| Read/search mail, threads                                    | R07                |
| Attachments (metadata, bounded text, authenticated download) | R08                |
| Drafts, replies, forwarding, controlled sending              | R09                |
| Mail organization and folders                                | R10                |
| Personal contacts                                            | R11                |
| Per-app consent, folder exclusion, activity, revocation      | R05, R06           |

## Development

- [Implementation plan](docs/development/implementation-plan.md)
- [Contributing](CONTRIBUTING.md) · [Development docs](docs/development/contributing.md)
- [Security policy](SECURITY.md) · [Support](SUPPORT.md)

Do not connect this project to a real mailbox during development. Use the
synthetic fixture environment (roadmap R02).

## Licence

MIT for this plugin's own code; see [LICENSE](LICENSE) and
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Roundcube itself is licensed
separately by its own project.
