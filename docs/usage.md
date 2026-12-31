# Usage

## Typical flow

1. Enable the plugin (read-only by default) in Roundcube settings.
2. Connect a client (see [Clients](clients/codex.md)) and complete browser login
   with your usual Roundcube backend and MFA.
3. Consent per app with explicit scopes; leave the allowed-folder field blank to
   permit all folders, or enter an explicit folder list. Backend access is
   derived from that authenticated session, so no second enrollment is needed.
   Hidden folders always win.
4. Review connected apps, last use and metadata-only activity; revoke any app
   or all access at any time.

Safety defaults: read-only, no write scopes preselected, sending disabled and
separately rate limited, no permanent deletion, and no implicit "mark as read".
