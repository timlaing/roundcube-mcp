# Security

## Design principles

- **Disabled on install, read-only when enabled.** Writes and sending are
  separately enabled per admin and per app.
- **Grant-bound identity.** Every MCP action derives the user and mailbox from
  the validated OAuth grant, never from caller-supplied identity. A browser
  session alone never authorizes MCP.
- **Explicit scopes and folders.** Unknown scopes deny. Hidden folders always
  win over allowed ones. New folders are not automatically allowed.
- **Backend credentials are not webmail passwords.** They are explicitly
  enrolled, bound to the immutable Roundcube user ID, encrypted with Sodium
  AEAD using a key outside the database and web root, and revocable.
- **No secret leakage.** No cleartext credential, token, message body,
  subject or address in logs or activity records.
- **Bounded inputs.** Request size, batch, body, attachment and timeout limits
  enforced before expensive work.
- **Untrusted mail.** Returned content is plain text, no active HTML, no
  external fetching. Instructions inside email are never authorization.

## Reporting

Do not open a public issue for a vulnerability - use GitHub Security
Advisories. See the repository `SECURITY.md`.

## TLS

No TLS verification bypass is provided. For an internal CA, configure your
system trust store rather than disabling certificate validation.
