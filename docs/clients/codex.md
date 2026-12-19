# Codex

[Codex](https://developers.openai.com/codex/mcp) is the primary acceptance
client for this project.

!!! warning "Not connectable yet"
There is no MCP endpoint in the scaffold. Setup instructions are added
and verified against current Codex docs in roadmap R07 (remote URL +
OAuth through Codex's supported configuration and login command).

Planned shape:

- Remote Streamable HTTP URL (HTTPS) provided by the Roundcube installation.
- OAuth browser login with PKCE, then explicit consent in Roundcube.
- No client-specific server code; standard MCP only.

Never paste real credentials into config examples or issues.
