# Roundcube MCP

An MCP server plugin for [Roundcube](https://roundcube.net/) webmail. It lets
AI clients read, search and organize mail on your own server under your own
permissions.

!!! note "Release candidate"
Installable and verified against synthetic Ubuntu 26.04.1 / PHP 8.5.4 /
Roundcube 1.6.11 environments with SQLite and MySQL 8.4. See
[verification evidence](development/verification.md) for what has been tested.

## What this is

- A native Roundcube plugin - no extra daemon, no second database.
- Streamable HTTP MCP endpoint with OAuth 2.0 (PKCE), per-app consent and scopes.
- Read-only by default; writes and sending are separately enabled.
- Folder isolation for private mail, encrypted backend credentials, and
  metadata-only activity.

## What this is not

No AI inference, no OCR or document conversion, no calendar, no queue service,
no separate MCP container in production, no permanent deletion tool.

## Start here

- [Installation](installation.md) - not available yet
- [Configuration](configuration.md) - settings and safe defaults
- [Clients](clients/codex.md) - Codex is the primary acceptance client
- [Tool reference](tools.md) - the proposed 26-tool contract
- [Security](security.md) and [Privacy](privacy.md)
- [Implementation plan](development/implementation-plan.md) and [verification evidence](development/verification.md)

Licensed MIT for this plugin's own code; see the repository `LICENSE` and
`THIRD_PARTY_NOTICES.md`.
