# Changelog

All notable changes to this project are documented here.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
releases use CalVer `YYYY.MM.N` (year, month, patch counter within the month).

## Initial release

### Added

- Native Roundcube plugin with Streamable HTTP MCP endpoint, OAuth 2.0
  authorization code + S256 PKCE, discovery metadata, consent, token
  refresh/rotation/revocation and client registration CLI.
- 36 MCP tools covering mail read/search/threads, attachments, drafts,
  reply/forward, controlled sending, message/folder management, personal
  contacts, native calendar events and additional address-book lookup,
  dispatched through a central scope and folder policy layer.
- Encrypted backend credential enrollment (libsodium), native Roundcube
  settings page, connected-app revocation and metadata-only activity.
- Migrations for MySQL/MariaDB, PostgreSQL and SQLite.
- Installation and configuration documentation, protected key provisioning and
  OAuth client registration CLI tools.

### Security

- Disabled on install, read-only by default, separate sending opt-in with
  per-user hourly cap, explicit folder allow/hidden filtering before backend
  calls, bearer-token-only authentication and PEEK reads that preserve Seen flags.

Subsequent releases are documented in
[GitHub Releases](https://github.com/timlaing/roundcube-mcp/releases).
