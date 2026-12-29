# Roundcube MCP

An MCP server plugin for [Roundcube](https://roundcube.net/) webmail. It lets
AI clients read, search and organize mail on your own server under your own
permissions.

- A native Roundcube plugin - no extra daemon, no second database.
- Streamable HTTP MCP endpoint with OAuth 2.0 (PKCE), per-app consent and scopes.
- Read-only by default; writes and sending are separately enabled.
- Folder isolation for private mail, encrypted backend credentials, and
  metadata-only activity.

## Get started

- [Installation](installation.md) - Composer or release ZIP, key provisioning and Apache configuration.
- [Configuration](configuration.md) - settings and safe defaults.
- [Usage](usage.md) - consent, credential enrollment and connected apps.
- [Tool reference](tools.md) - all 26 tools, inputs and permissions.
- [Security](security.md) and [Privacy](privacy.md) - permission model and data handling.
- [Clients](clients/codex.md) - connecting Codex and other MCP clients.

Source code and releases: <https://github.com/timlaing/roundcube-mcp>.
