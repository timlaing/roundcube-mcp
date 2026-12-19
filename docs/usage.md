# Usage

!!! warning "Not usable yet"
No tools exist in the scaffold. This page describes the intended workflow
from the implementation plan.

Once implemented (roadmap R04-R11), the intended flow is:

1. Enable the plugin and read-only access in Roundcube settings.
2. Enrol an authorized backend credential for your mailbox (never your
   webmail password scraped from a session).
3. Select exactly which folders the AI client may see; hidden folders always
   win.
4. Connect a client (see [Clients](clients/codex.md)) and consent per app with
   explicit scopes.
5. Review connected apps, last use and metadata-only activity; revoke any app
   or all access at any time.

Safety defaults: read-only, no write scopes preselected, sending disabled and
separately rate limited, no permanent deletion, and no implicit "mark as read".
