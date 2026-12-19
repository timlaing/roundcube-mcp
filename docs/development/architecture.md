# Architecture

!!! warning "Scaffold - evidence pending"
This page is completed by roadmap R03 with measured evidence. Nothing below
is validated yet.

## Intended shape

One Roundcube plugin directory (`roundcube_mcp`), one entry class
(`roundcube_mcp extends rcube_plugin`), namespaced PHP (`RoundcubeMcp\`) with
Composer autoloading. No Roundcube core modifications. Only MCP transport and
authorization protocol routes are exposed; everything else uses normal
authenticated Roundcube actions.

```text
Codex / MCP client --HTTPS, OAuth bearer--> Roundcube MCP plugin
User in Roundcube --native login/consent--> Roundcube MCP plugin
Roundcube MCP plugin --> grant + folder policy --> Roundcube APIs
Roundcube APIs --> IMAP / SMTP / contacts
Roundcube MCP plugin --> existing Roundcube DB
```

## Separation of concerns

Transport, authorization/policy, mail, contacts, settings and persistence are
separated only where they need distinct testing. No DI framework, message bus,
ORM or separate admin app.

## Decisions R03 must prove (with evidence)

1. Plugin boot, routing, settings hook, user identity and DB access on RC 1.6
   and 1.7.
2. A narrowly exposed MCP endpoint bootstrapping Roundcube in a dedicated
   request context without a browser cookie or session tampering; private
   files denied by the web server.
3. Native storage, SMTP, MIME and address book APIs usable with an authorized
   user/backend context on both releases.
4. Composer-resolved MCP and OAuth libraries coexist with Roundcube's
   dependencies and PHP minimum (prefer official `mcp/sdk` and a maintained
   OAuth server library such as League OAuth2 Server).
5. Licence implications of distributing the plugin and bundled dependencies.

If a native API cannot operate safely in a separate authorized request, R03
stops and reports the incompatibility - no second backend service, no auth
bypass.
