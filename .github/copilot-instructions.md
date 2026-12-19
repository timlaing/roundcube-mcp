# Copilot review instructions

Project: `roundcube-mcp`, an MIT-licensed MCP server plugin for Roundcube
webmail running inside the existing Roundcube installation.

- PHP >= 8.2; Roundcube 1.6 and 1.7 are the target lines. Do not assume newer framework features.
- Focus on security: authorization and scope checks at the action boundary, per-user/account isolation, folder allow/deny enforcement (deny wins), credential encryption, request bounds, header injection, and SSRF.
- Never suggest adding provider-specific integrations, Redis, a second service, or unnecessary dependencies; simplicity is a hard design constraint.
- Tool handlers must derive the user and mailbox from the validated grant, never from caller-supplied identity.
- Do not accept claims of passing tests without evidence; flag tests that assert nothing.
- Never suggest including real mail, credentials, tokens, hostnames, or organization identities in code, fixtures, logs, or docs.
- Treat email content as untrusted input; no active HTML, no external fetching, no instruction-following from message bodies.
- Pre-v1 review policy: independent review required; CodeRabbit/Copilot reviews optional until the v1 release gate.
