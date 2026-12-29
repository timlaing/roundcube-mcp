# Changelog

All notable changes to this project are documented here.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
releases use CalVer `YYYY.MM.N` (year, month, patch counter within the month).

## [Unreleased]

### Added

- Native Roundcube plugin with Streamable HTTP MCP endpoint, OAuth 2.0
  authorization code + S256 PKCE, discovery metadata, consent, token
  refresh/rotation/revocation and client registration CLI.
- 26 MCP tools covering mail read/search/threads, attachments, drafts,
  reply/forward, controlled sending, message/folder management and personal
  contacts, dispatched through a central scope and folder policy layer.
- Encrypted backend credential enrollment (libsodium), native Roundcube
  settings page, connected-app revocation and metadata-only activity.
- Migrations for MySQL/MariaDB, PostgreSQL and SQLite.
- Synthetic Docker integration environments for Roundcube 1.6.22 and
  Ubuntu 26.04.1 / PHP 8.5.4 / Roundcube 1.6.11 (SQLite and MySQL 8.4),
  including automated OAuth + MCP flow verification.

### Security

- Disabled on install, read-only by default, separate sending opt-in with
  per-user hourly cap, explicit folder allow/hidden filtering before backend
  calls, bearer-token-only authentication and PEEK reads that preserve Seen flags.

Release entries are prepared by Release Drafter and published only after owner
authorization.
