# Codex

[Codex](https://developers.openai.com/codex/mcp) is the primary acceptance
client for this project.

The MCP endpoint uses OAuth 2.0 authorization code with S256 PKCE and standard
discovery metadata.

Connection shape:

- Remote Streamable HTTP URL: `<public_base_url>/mcp.php?route=mcp` over HTTPS.
- Standard RFC 9728 protected-resource metadata:
  `<origin>/.well-known/oauth-protected-resource<base_path>/mcp.php?route=mcp`
  (also served at the root and base-path variants, and advertised in the
  `WWW-Authenticate` challenge on 401 responses).
- Standard RFC 8414 authorization-server metadata:
  `<origin>/.well-known/oauth-authorization-server<base_path>`, where `<origin>`
  and `<base_path>` come from `roundcube_mcp_public_base_url`; `issuer` matches
  that configured HTTPS base URL.
- Legacy `<public_base_url>/mcp.php?route=.well-known/oauth-authorization-server`
  and `.../route=.well-known/oauth-protected-resource` endpoints remain for
  backwards compatibility.
- OAuth browser login with PKCE, then consent and per-app grant in Roundcube.
- Bearer tokens are accepted only in the `Authorization` header.
- No client-specific server code; standard MCP only.

Never paste real credentials into config examples or issues.
