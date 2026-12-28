# Codex

[Codex](https://developers.openai.com/codex/mcp) is the primary acceptance
client for this project.

!!! note "Client smoke test"
The MCP endpoint and OAuth 2.0 authorization-code + S256 PKCE flow are
implemented and verified with the automated flow test. A live Codex client
connection against a synthetic HTTPS installation is the remaining client
verification step.

Connection shape:

- Remote Streamable HTTP URL: `<public_base_url>/mcp.php?route=mcp` over HTTPS.
- OAuth discovery: `<public_base_url>/mcp.php?route=.well-known/oauth-authorization-server`
  and `.../route=.well-known/oauth-protected-resource`.
- OAuth browser login with PKCE, then consent and per-app grant in Roundcube.
- Bearer tokens are accepted only in the `Authorization` header.
- No client-specific server code; standard MCP only.

Never paste real credentials into config examples or issues.
