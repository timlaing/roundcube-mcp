# Codex

[Codex](https://developers.openai.com/codex/mcp) is the primary acceptance
client for this project.

!!! warning "End-to-end client verification tracked in R14"
The MCP endpoint and OAuth 2.0 authorization-code + S256 PKCE flow are
implemented. A live Codex connection, consent and tool-call verification
against a synthetic installation are still required before v1.0.

Connection shape:

- Remote Streamable HTTP URL: `<public_base_url>/mcp.php?route=mcp` over HTTPS.
- OAuth discovery: `<public_base_url>/mcp.php?route=.well-known/oauth-authorization-server`
  and `.../route=.well-known/oauth-protected-resource`.
- OAuth browser login with PKCE, then consent and per-app grant in Roundcube.
- Bearer tokens are accepted only in the `Authorization` header.
- No client-specific server code; standard MCP only.

Never paste real credentials into config examples or issues.
