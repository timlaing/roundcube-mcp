# Security

## Design principles

- **Disabled on install.** Write and send access are enabled by default at the
  admin layer but require explicit per-app consent (mail.write / mail.send
  scopes). Administrators may restore read-only or no-send mode via
  `roundcube_mcp_read_only` and `roundcube_mcp_allow_send`.
- **Grant-bound identity.** Every MCP action derives the user and mailbox from
  the validated OAuth grant, never from caller-supplied identity. A browser
  session alone never authorizes MCP.
- **Explicit scopes and folder exclusions.** Unknown scopes deny. Hidden folders
  always win. A blank allowed-folder list means all folders are permitted.
- **Backend access comes from OAuth consent.** When you approve a client in the
  browser, Roundcube's authenticated session credentials (backend user, host,
  port, TLS and decrypted password) are stored encrypted per `(user_id, client_id)`
  using Sodium AEAD with a key outside the database and web root. MCP requests
  never use the browser session cookie directly, and revoking the app deletes
  that stored backend credential.
- **No secret leakage.** No cleartext credential, token, message body,
  subject or address in logs or activity records.
- **Bounded inputs.** Request size, batch, body, attachment and timeout limits
  enforced before expensive work.
- **Untrusted mail.** Returned content is plain text, no active HTML, no
  external fetching. Instructions inside email are never authorization.

## Client ID Metadata Documents

`roundcube_mcp_allow_cimd` is enabled by default. When enabled, a client may use an
HTTPS URL as `client_id` pointing to a self-hosted JSON metadata document; no
admin client registration is needed, but browser login and explicit consent
still apply. The fetcher allows HTTPS port 443 only, enforces TLS verification,
follows no redirects, caps the response at 5 KiB and 3 seconds, pins DNS to
public IPs, and never fetches `logo_uri`, `client_uri` or `jwks_uri`. Only public
PKCE clients (`token_endpoint_auth_method: none`) are accepted. There is no
client identity allowlist in this iteration: the consent screen displays the
client hostname and a first-time-host warning, and grants remain revocable.
Administrators may disable CIMD by setting `roundcube_mcp_allow_cimd = false`.

## Token revocation (RFC 7009)

The revocation endpoint (`mcp.php?route=revoke`) accepts a form-encoded `token`
and optional `token_type_hint` with client credentials via HTTP Basic or form
parameters. Confidential clients must authenticate with their registered secret;
public PKCE clients identify themselves with `client_id`. Client authentication
failures receive HTTP 401, and valid tokens belonging to another client are
refused without revocation. Unknown, malformed, expired and already-revoked
tokens all receive an indistinguishable HTTP 200 response.

Revoking an access token also revokes its paired refresh token, and revoking a
refresh token also revokes the access token issued alongside it. "Revoke all
apps" in Roundcube settings invalidates all access tokens, refresh tokens,
pending authorization codes, grants and all stored per-client backend credentials.

## Reporting

Do not open a public issue for a vulnerability - use GitHub Security
Advisories. See the repository `SECURITY.md`.

## OAuth resource indicators (RFC 8707)

Tokens are issued for the single configured MCP resource identifier
(`DiscoveryMetadata::resource()`, i.e. `publicBaseUrl() + '/mcp.php?route=mcp'`)
and carry it as a dedicated `resource` claim. The protected-resource metadata
advertises that same identifier. The resource server rejects bearer tokens whose
`resource` claim does not match the configured resource, while preserving
League's client identity in `aud[0]`. Authorization and token requests accept a
missing or matching `resource` parameter and reject mismatched ones with
`invalid_target`. Refresh tokens are bound to the same resource and refresh
exchanges for a different resource are rejected. Client identity, per-user and
per-app consent, scopes and folder restrictions are unchanged.

## TLS

No TLS verification bypass is provided. For an internal CA, configure your
system trust store rather than disabling certificate validation.
