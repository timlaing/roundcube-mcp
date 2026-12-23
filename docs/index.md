# Roundcube MCP

An MCP server plugin for [Roundcube](https://roundcube.net/) webmail. It lets
AI clients read, search and organize mail on your own server under your own
permissions.

!!! warning "Pre-release scaffold"
Nothing here is installable or usable yet. The plugin is being built issue
by issue from the [roadmap](roadmap.md). Versions listed anywhere in these
docs are targets, not verified support claims.

Current state: repository, CI, synthetic test environment and plugin
architecture validated (R00-R03); the MCP endpoint exists but fails closed
until R04. The docs site itself is deployed from `main`.

## What this will be

- A native Roundcube plugin - no extra daemon, no second database.
- Streamable HTTP MCP endpoint with OAuth (PKCE), per-app consent and scopes.
- Read-only by default; writes and sending are separately enabled.
- Folder isolation for private mail, encrypted backend credentials, and
  metadata-only activity.

## What this is not

No AI inference, no OCR or document conversion, no calendar, no queue service,
no separate MCP container in production, no permanent deletion tool.

## Start here

- [Installation](installation.md) - not available yet
- [Configuration](configuration.md) - planned settings and safe defaults
- [Clients](clients/codex.md) - Codex is the primary acceptance client
- [Tool reference](tools.md) - the proposed 26-tool contract
- [Security](security.md) and [Privacy](privacy.md)
- [Roadmap](roadmap.md) and the [implementation plan](development/implementation-plan.md)

Licensed MIT for this plugin's own code; see the repository `LICENSE` and
`THIRD_PARTY_NOTICES.md`.
