# Architecture

Validated by roadmap R03 on 2026-12-20 against real Roundcube **1.6.22** and
**1.7.7** (Docker images, both shipping PHP 8.4.29) in the synthetic
environment (`dev/compose.yml`, GreenMail IMAP/SMTP, Mailpit sink, SQLite DB).
The PHP 8.2 minimum is enforced separately in CI.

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

## Evidence (validated)

| Claim                     | Evidence                                                                                                                                                            |
| ------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Plugin discovery and load | Plugin mounted at `plugins/roundcube_mcp`, enabled via Roundcube `plugins` config; `init()` runs on every request                                                   |
| Local config merge        | `rcube_plugin::load_config()` patches `config.inc.php` over the global config (`mcp.php` observed `roundcube_mcp_enabled=true` from the fixture config)             |
| Dedicated request context | `mcp.php` boots `rcmail::get_instance()` and answers JSON without any browser cookie; in CLI the probe shows `session_status=PHP_SESSION_NONE` and no `REMOTE_ADDR` |
| Native DB access          | `rcmail_utils::db()` connects to the existing Roundcube database                                                                                                    |
| Migration structure       | `SQL/<provider>.initial.sql` executed via prefix-aware `rcube_db::exec_script()`; schema version row; idempotent (probe: `version: 1` twice)                        |
| Native IMAP               | `rcmail::login()` with an explicitly authorized synthetic user; 4 folders listed                                                                                    |
| Native contacts           | `get_address_book(0, true)->insert()` + `search()` found the contact                                                                                                |
| Native SMTP               | `smtp_init(true)` + `send_mail()` delivered to the local sink                                                                                                       |
| Private files denied      | HTTP 403 for `SQL/`, `src/`, `tests/`, `composer.json`, `config.inc.php.dist`, `roundcube_mcp.php`                                                                  |
| MCP route reachable       | `mcp.php` returns the fail-closed JSON `not_implemented` (R04 replaces it)                                                                                          |

## Dependencies (R03 decision)

| Package                | Version | Licence    | PHP         | Notes                                                                              |
| ---------------------- | ------- | ---------- | ----------- | ---------------------------------------------------------------------------------- |
| `mcp/sdk`              | 0.10.0  | Apache-2.0 | ^8.2        | Official MCP PHP SDK; ships `StreamableHttpTransport`, server and protocol classes |
| `league/oauth2-server` | 9.5.0   | MIT        | ~8.2 - ~8.6 | Maintained OAuth 2.0 authorization/resource server                                 |

Both install cleanly with the project lock file. Licence compatibility: the
plugin stays MIT; Roundcube is GPL with plugin exceptions and is not bundled;
the SDK is Apache-2.0 and the OAuth library MIT (see `THIRD_PARTY_NOTICES.md`).

## Decisions

1. **MCP endpoint is the standalone `mcp.php`**, not an `index.php` action.
   Roundcube actions run behind the login page for unauthenticated requests
   and are coupled to the webmail session; a narrow entry file keeps the MCP
   route explicit and lets R04 validate bearer tokens itself. It still boots
   the ordinary Roundcube runtime (config, DB, plugins) and never touches
   another user's session.
2. **Migrations are idempotent SQL files** executed through the native DB
   handle. `list_tables()` is cached per connection and a deliberately failing
   query poisons `rcube_db`'s error state, so the implementation avoids both.
3. **Private files are protected in the plugin's `.htaccess`**: everything is
   denied except static `skins/` assets and `mcp.php`. Nginx equivalent is
   documented for administrators.
4. **Configuration is read through `RoundcubeMcp\Config`**, which validates
   types and bounds and falls back to safe defaults (disabled, read-only).

## Known constraints

- Roundcube's Docker images pin PHP 8.4; the 8.2 minimum is covered by CI, not
  by those images.
- The fixture SMTP sink accepts no authentication, so the integration config
  clears `smtp_user`; a real deployment uses the mail account's SMTP auth.
- GreenMail authenticates by local part unless `-Dgreenmail.users.login=email`
  (set in the fixture compose).

## Open for R04+

- OAuth flow, grant/token persistence and Streamable HTTP handling with the
  SDK.
- Backend credential enrolment, encryption and scope/folder policy.
- Settings UI consent/revocation hooks.
