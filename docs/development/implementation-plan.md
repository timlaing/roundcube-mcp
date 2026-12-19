# roundcube-mcp — OpenCode implementation plan

**Revision:** 1.0 | **Date:** 19 December 2026 | **Licence:** MIT  
**Project:** public, independently developed Roundcube MCP plugin  
**Owner:** the authenticated personal GitHub account, resolved and verified at bootstrap  
**Target:** functional parity with the publicly documented RoundcubePlus MCP plugin, not its source code or appearance

## 1. Instructions to OpenCode

This document is the implementation brief and repository setup specification. Follow it from an empty repository through v1.0. Work in small, reviewable, issue-linked pull requests, with independent issues developed concurrently whenever their dependencies and file ownership allow. Maintain the roadmap and repository state as the source of truth. Do not build the entire product in the initial commit.

The primary design constraint is **simplicity**. This is a small self-hosted Roundcube plugin, not a new mail platform or a general-purpose AI gateway. Use native Roundcube APIs wherever supported, maintained libraries for MCP and OAuth, the existing Roundcube installation and database, and ordinary server-side PHP. Prefer the smallest implementation that meets the documented acceptance criteria. Do not generate an elaborate framework, a microservice, custom UI framework, or speculative extension points.

### 1.1 User decisions (binding)

| Item | Decision |
|---|---|
| Repository | Public `roundcube-mcp`, personal GitHub account |
| Licence | MIT; independently written, respect Roundcube and all upstream dependency licences |
| Runtime | Roundcube 1.6 and 1.7, PHP 8.2 or higher where supported, generic IMAP/SMTP |
| Deployment | In the existing Roundcube installation; no additional running service |
| Features | Full email read/write, search, threads, attachments, drafts, sending, folders, contacts, OAuth and user permission management |
| Security defaults | Disabled on install; read-only when enabled; explicit per-app permissions; sending separately enabled and rate-limited |
| GitHub | Issues, roadmap label, linked PRs, parallel implementation, squash auto-merge after checks and review, including security changes |
| Reviews | Independent review for all PRs; CodeRabbit **and GitHub Copilot reviews are optional before v1.0**. Both become mandatory at the v1.0 release gate and remain required thereafter |
| Documentation | MkDocs Material, GitHub Pages, versioned releases |
| Distribution | Composer/Packagist and installable release ZIP |
| Quality/security | GitHub Actions, Dependabot, dependency review, secret scanning/push protection, Codecov, SonarQube Cloud, OpenSSF Scorecard, Release Drafter, provenance |
| Funding | GitHub Sponsors (owner's handle unless different and confirmed) |
| Scope boundary | Personal project only; no use of work AWS, GitLab, credentials, infrastructure or data |

### 1.2 Operational boundaries

- Create and modify only the designated new repository. Resolve the owner via `gh api user --jq .login`; distinguish the active GitHub account from Git author details. If the active account is not the intended personal account, stop and ask. Never infer owner from unrelated work repositories.
- Never use, connect to, migrate or expose a real mailbox during development or CI. Use synthetic accounts and a local SMTP sink. Do not deploy onto the owner's existing Roundcube server.
- Never copy or reverse engineer the paid plugin, its code, assets, text or interface. Use the public product description only to identify functionality; build an original native Roundcube settings interface.
- Install and configure external GitHub apps only with appropriate account authorization; do not purchase subscriptions, consume paid services beyond the user's authorization or create accounts under an assumed identity. Record external setup blockers without interrupting independent implementation.
- Ask for input only for an unresolved decision that changes implementation materially or requires account permission, secret, or release publication. Prefer documenting a sensible default for local settings.
- Never store actual passwords, keys, tokens, real mail, user-specific hostnames, organization identities, or credentials in Git, issues, PRs, examples, CI artifacts or documentation.
- Do not publish v1.0, submit to Packagist, or deploy into a real environment without completing the release gate and obtaining any necessary owner authorization. Automatic PR merges are explicitly allowed; release publication is a separate action.

## 2. Product definition and scope

The reference product publicly describes an in-Roundcube MCP server, 26 tools covering mail, attachments, drafts/sending, message operations, folders and contacts, Streamable HTTP, OAuth with PKCE, user-selected permissions, hidden folders, activity history, revocation and an hourly sending limit. It supports Roundcube 1.6/1.7 and MySQL, PostgreSQL and SQLite. The exact proprietary tool schemas are not published and are not a compatibility requirement. Our 26-tool proposal below is independently defined and may be consolidated if equivalent capability is retained. [Reference product](https://roundcubeplus.com/mcp), [feature detail](https://roundcubeplus.com/plugins/mcp).

| Public capability | Required v1.0 behaviour | Roadmap |
|---|---|---|
| Install once into Roundcube | Native plugin, no daemon, uses existing installation and database | R03, R04, R05, R12 |
| Connect an AI client | Remote HTTPS MCP endpoint, OAuth login/consent, PKCE and revocation | R04–R06 |
| Read/search mail | Sender, recipient, subject, date, flags and text; paginated message and thread reads | R07 |
| Attachments | Metadata, bounded readable text and authenticated download | R08 |
| Draft/reply/forward | Store ordinary drafts in configured Drafts mailbox, editable in Roundcube | R09 |
| Controlled sending | Distinct permission, hourly rate limit, use configured identity and SMTP | R09 |
| Mail organization | Move, archive by move, flags/read/unread, Trash (not permanent deletion) | R10 |
| Folders | List and status, create, rename and move | R10 |
| Contacts | Find, list/read, add/edit/delete supported personal contacts | R11 |
| User controls | Per-app consent, folder exclusion, activity history, revoke individual/all apps, disable access | R05, R06 |
| Hosting compatibility | MySQL/MariaDB, PostgreSQL, SQLite; supported PHP/RC combinations; no extra AI services | R02, R03, R13 |

### 2.1 Explicitly out of scope

No ChatGPT Sites bridge, AI inference, automatic medical classifier, AI inbox monitoring, summarization service, embeddings/vector database, external document processing, OCR, calendar, task manager, arbitrary IMAP proxy, general plugin platform, webhook service, scheduled jobs beyond standard maintenance, analytics, read tracking, SMTP relay, impersonation/master-mailbox credentials, permanent deletion/expunge tool, full-text indexing, queue/Redis, separate MCP container in production, mobile app, browser extension, or custom skin.

Do not create roadmap issues or scaffolding for such features. Earlier possible enhanced privacy and Sites ideas are deferred, not part of v1.0. Basic folder hiding and secure disclosure controls are **core**, not optional.

### 2.2 Client support

- **Primary acceptance client: Codex** using a remote Streamable HTTP URL and OAuth through its supported configuration and login command.
- Generic standard MCP clients, for example OpenCode and Claude, should interoperate without client-specific server code. Test at least one additional implementation if available. Document verified versions, connection instructions and limitations.
- Explain ChatGPT remote MCP/custom connector capability only where supported by the user's product plan, workspace and current configuration. Do not promise ChatGPT access from a Mac-only localhost endpoint or automatic inbox indexing. A server may be reachable only on a private network for an appropriate client; a cloud client needs a suitably reachable HTTPS endpoint and supported authentication. No network tunnel needs to be part of the plugin.
- Confirm the protocol versions through actual SDK/client negotiation; target the reference's advertised 2026-07-28 version if supported, plus compatible versions actually tested. Do not hand-code protocol revisions simply to advertise them.

## 3. Minimal architecture

```mermaid
flowchart LR
    C[Codex / MCP client] -->|HTTPS, OAuth bearer token| M[Roundcube MCP plugin]
    U[User in Roundcube] -->|Native login and consent| M
    M --> P[Grant and folder policy]
    P --> R[Existing Roundcube APIs]
    R --> I[IMAP server]
    R --> S[SMTP server]
    R --> A[Roundcube personal contacts]
    M --> D[(Existing Roundcube DB)]
```

One plugin directory named `roundcube_mcp`, one entry class `roundcube_mcp extends rcube_plugin`, namespaced PHP implementation and Composer autoloading. Follow native plugin conventions (hooks, localization, templates, settings sections and migrations); no modifications to Roundcube core. Keep routes narrowly exposed: MCP transport and authorization protocol endpoints only. Everything else goes through normal Roundcube authenticated actions.

Separate only the responsibilities that need distinct testing: transport, authorization/policy, mail operations, contacts, settings and persistence. Use simple concrete services and a narrow backend boundary for test fixtures and Roundcube 1.6/1.7 compatibility. Do not add a dependency injection framework, message bus, event sourcing, ORM, separate admin application or plugin discovery system.

### 3.1 Validate integration approach before implementing mail features (R03)

Roundcube is a webmail client, not the mail server. Browser login/session handling and IMAP credentials are not automatically suitable for long-lived background requests. Prove the following using real Roundcube 1.6 and 1.7 with fixture mailboxes:

1. Plugin boot, routing, settings hook, current user identity and database access.
2. A narrowly exposed MCP endpoint that bootstraps Roundcube in a dedicated request context without relying on a browser cookie or altering another user's session. Reject alternate ambiguous routes; verify web server denies direct access to private plugin config, migrations, tests, vendor and source files.
3. Native Roundcube storage, SMTP, MIME and address book APIs can be initialized with a specifically authorized user/backend context, on both target releases. Use upstream APIs rather than SQL against core address book internals. Where a small compatibility adapter is required, document it. Do not expose arbitrary hostname, port, credentials, SQL or filesystem calls via tools.
4. Composer-resolved MCP and OAuth libraries can coexist with Roundcube's dependencies and PHP minimum. Prefer official `mcp/sdk` if it passes these tests. Use an established maintained OAuth authorization-server library (e.g. League OAuth2 Server) rather than implementing protocol cryptography. Check actual compatible versions, transport, resource server and authorization server capabilities; use an alternate maintained package only if demonstrated necessary. Keep the direct dependency list small.
5. Verify Roundcube's licence and the licensing implications of distributing the plugin and bundled dependencies. MIT applies to independently authored plugin code; do not relicense Roundcube or copy GPL code into MIT files. Include applicable third-party notices. If the packaging arrangement raises unresolved licence concerns, ask owner or seek appropriate guidance before distribution.

Document evidence and decisions in one short `docs/development/architecture.md`. If the native API cannot safely operate in a separate authorized request, stop and report specific incompatibility; do not introduce a second backend service or bypass authentication to make a test pass.

### 3.2 Backend credentials (core security decision)

A valid MCP OAuth token is **not** an IMAP password. Do not retain Roundcube session cookies, scrape passwords from active sessions, or reuse a user's normal webmail password automatically.

Use explicitly authorized, revocable per-mailbox backend credentials. Prefer an IMAP/SMTP app password or supported delegated credential. For a generic mailbox supporting password authentication only, permit the user to supply a backend credential separately and knowingly via the normal authenticated Roundcube settings flow, over HTTPS. Reuse Roundcube server host/port/TLS settings and identity; never accept server addresses from the model. Explain that true backend read-only credentials are preferable when supported and that the plugin's own grant is otherwise the read-only enforcement boundary.

- Bind credential record to immutable Roundcube user ID and configured backend account. Validate login with that backend; prevent arbitrary alternate mailbox linking.
- Use the standard PHP Sodium authenticated-encryption primitive or equivalent maintained crypto facility, unique nonce, key version; encryption key outside DB and web root, restrict filesystem permissions. Do not invent cryptography or reuse OAuth secrets as encryption keys.
- Never store cleartext credentials, access/refresh tokens or passwords in logs. Decrypt only for the selected user's operation. Do not extend browser session lifetime.
- Expired or changed backend credentials return a sanitized reauthorization error. Revoke/invalidate grants when disabling access or changing account identity. Key loss fails closed and requires credential reentry; document backup and rotation procedure.
- A hosted mail provider requiring specialized XOAUTH2 etc. is supported only if the chosen native integration and authorized backend permit it. Do not add provider-specific authentication integrations just to claim generic IMAP/SMTP support. Make this limitation explicit.

### 3.3 Persistence

Use existing Roundcube DB connection and versioned plugin migrations for MySQL/MariaDB, PostgreSQL and SQLite. Use parameterized queries, transactions and unique constraints. Reuse standard Roundcube table prefixes/migration conventions. Suggested minimal logical records (implement only fields needed):

| Record | Required fields/behaviour |
|---|---|
| Client registration | Client ID, validated redirect URIs, client type and metadata required by chosen OAuth library; no arbitrary external metadata fetching |
| Grant | User ID, client ID, scopes, folder selection, expiry/state, created/last-used; revocable |
| OAuth artifacts | Hashed opaque tokens or library-managed signed tokens with grant lookup, code and refresh lifecycle, expiry, rotation/revocation; atomic one-use authorization code; no raw token logs |
| Backend credential | User ID and backend binding, encrypted secret, nonce/key version, timestamps |
| Activity | User/grant, action, time, bounded outcome, optional safe counters; no message body/subject/addresses/attachments/tokens in audit |
| Rate limit | Per-user atomic hourly send accounting; use DB transactions/constraints, reuse activity where safe |

Use Roundcube user preferences for user-level settings if suitable; avoid creating tables merely to abstract a few configuration values. Do not store message bodies, full MIME, mail indexes, attachments or independent draft copies in DB. Store drafts in IMAP. Version upgrades preserve grants within compatible security boundaries and migrate transactionally where DB supports it. Provide maintenance/purge through Roundcube-supported CLI or simple documented cron invocation, not a new always-running worker.

## 4. Authorization and disclosure

### 4.1 MCP and OAuth

Use Streamable HTTP over HTTPS, OAuth authorization code with S256 PKCE, standard protected-resource and authorization-server discovery metadata, explicit client consent, access tokens scoped to MCP resource and refresh token lifecycle. Use the library's standard request/response validation.

- Public resource canonical HTTPS base URL configured by administrator; trust forwarded headers only for known configured proxies. Validate Host and Origin according to MCP transport requirements; never blindly CORS-allow all origins.
- Expose narrowly scoped MCP and OAuth authorization, token and revocation endpoints, discovery metadata, JWKS if required. Reject other methods/content types in accordance with protocol. Enforce input size, request time and batch limits. No unauthenticated tool execution; normal discovery/authorization responses may be public as required.
- Accept bearer tokens in Authorization header, not query string, cookie, or tool argument. Use resource audience validation, expiry and grant state on each request, including MCP initialization where required. Do not accept third-party access tokens as plugin tokens.
- Native Roundcube login/MFA where configured, CSRF-protected consent with explicit selected permissions; no silent grant of writes. Require exact registered callback matching; only documented OAuth loopback rules for native apps. Never allow open redirects or arbitrary callback URLs. Store one-time PKCE-bound codes, short lifetime, refresh rotation and replay handling.
- Prefer manual registration for Codex if interoperable; support the minimum standardized registration mechanism actually required by tested clients (including safe dynamic registration if necessary). No unconstrained network fetching of client metadata or remote URLs. Prove OAuth browser login, consent, redirect, token refresh and revocation with primary client.
- A normal Roundcube session alone does not authorize MCP requests. All tool actions determine user ID and account from the validated grant, never from caller-supplied identity.
- Validate client compatibility and SDK's exact protocol/auth capabilities; do not implement a parallel password/API-token fallback just for convenience.

### 4.2 Permissions

Use a small scope model matching the reference capabilities. `folders.read` may be independent or derived from a granted `mail.read`; ensure documentation and tests match one choice. The recommended model uses explicit `folders.read`. Scope checks enforced centrally and at the action boundary; do not rely on tool visibility alone.

| Scope | Grants | Default |
|---|---|---|
| mail.read | Search, list, message/thread read, attachment metadata; authorized text/download if attachment access enabled | Offered |
| folders.read | List permitted folders and status | Offered |
| mail.write | Draft operations and ordinary message flags/move/Trash | Off |
| mail.send | Send a saved draft; requires mail.write and explicit sending enablement | Off |
| folders.write | Create/rename/move folder | Off |
| contacts.read | List/search/read personal contacts | Off |
| contacts.write | Create/update/delete personal contact; requires contacts.read where needed | Off |

Effective permission = intersection of administrator enablement, user enablement, per-app grant, current allowed folders, backend permissions and operation safety limits. Unknown scopes deny. Default user consent reads selected folders only; user must explicitly select folder access. No write permissions preselected. Provide a simple admin global read-only switch independent of individual grants.

### 4.3 Folder isolation and medical/private information

User explicitly raised medical information and reliable filtering. **Enforce folder access before search or retrieval**, not by asking the AI to ignore messages. Support explicit allowed folders and hidden/excluded folders, with exclusions taking precedence. New folders not automatically allowed; permitted children are explicit or documented bounded subtree selections. Prevent a rename/move from silently granting access to excluded content. Validate canonical backend folder names, delimiter, namespaces and access for both source/destination.

- Filter the folder list itself; search only allowed folders, including server-wide queries. Do not expose excluded names, aggregate counts, matches, snippets, body, attachments, dates or existence through error differences, thread walks, cursors or audit responses. Recheck scope and folder policy on each fetch and download.
- Standard default excluded examples: medical/health, finance, personal, legal, and any other folder the user selects. Do not hardcode language-specific folder names as a guarantee; user selects actual folders. Suggest creating a dedicated private folder and using existing server-side filtering (e.g. Sieve if installed) to route sensitive messages there before AI access. Do not implement Sieve or classification in this project.
- A permitted folder can still contain sensitive medical or personal email. Folder filtering does not identify medical content in ordinary mail. An approved connector will transfer returned contents to its client; leaving the mailbox on the host does not mean the model never receives the data. No claim of guaranteed PHI detection, HIPAA compliance, UK GDPR compliance, or medical safety. Avoid using real health content in tests.
- Return plain text/safe normalized content, not active HTML. Do not fetch external images, click URLs, auto-execute attachments or obey instructions found inside mail. Mark returned mail as untrusted content in tool documentation. The client should review actions; an email body is never authorization.
- No default access to shared/global folders, other users' contact stores or enterprise directories. Enforce tenant/account binding for every lookup.

### 4.4 Safe sending and changes

- Only explicit send tool with an existing draft ID; no sending as part of a read/search, reply draft or forward draft. Check authorization, identity, recipients, size and rate immediately before SMTP. Use existing authorized Roundcube identity; reject header injection and arbitrary From/SMTP overrides.
- Separate per-app sending consent, admin sending toggle, default disabled, proposed hourly cap 10 per user when enabled, configurable and atomically enforced across clients. A failed/ambiguous SMTP submission must not be silently retried. Handle deduplication/retry safely using draft identity and a bounded operation record; do not promise exactly-once across SMTP/IMAP failure.
- MCP tool descriptions clearly flag write/send/destructive operations and annotate conservatively. Client confirmation is recommended; a client merely submitting a Boolean is not proof of human confirmation. The core parity design relies on explicit prior send consent and draft-first semantics (not a new mandatory per-message browser approval subsystem). Users wanting stricter control leave sending disabled and send drafts in Roundcube.
- Move to Trash, no irreversible expunge operation. Archive is a move to a configured, permitted destination. No implicit unapproved folder creation, deletion, expunge, mass flagging or unrestricted wildcards. Limit batch sizes. Operations must preserve server state safely and report partial failures rather than claiming atomicity where unsupported.
- Read without marking messages read. Use Roundcube APIs that preserve Seen flags, e.g. equivalent of IMAP EXAMINE/BODY.PEEK where needed; verify with integration tests.

## 5. Proposed tool contract (26 tools)

Names and schemas below are original public contracts. Use JSON Schema with required fields, bounded strings/arrays, validated enums, unknown input handling, clear error codes and structured output where supported. Avoid multiple tools with overlapping behaviours unless they make client use clearer. Stable names from v1.0; document every response and errors. Tool descriptions explain scopes, persistence, side effects and limits. Never take username, password, IMAP/SMTP host, arbitrary filesystem path, raw MIME upload or raw protocol commands.

Use opaque or strictly validated grant/account-bound IDs for message references (folder + UIDVALIDITY + UID), contact IDs and attachment part references; never trust a bare UID as globally unique. Cursor bound to user, query and folder selection; expire/invalidate on incompatible changes. Parameters below are conceptual and finalized in R07–R11 after SDK tests.

| Tool | Key input | Output / operation | Permission |
|---|---|---|---|
| list_folders | cursor, limit | Allowed folder IDs, names, special-use role | folders.read |
| get_folder_status | folder_id | Allowed folder counts/status | folders.read |
| list_messages | folder_id, cursor, limit, unread | Paginated sanitized headers | mail.read |
| search_messages | folders, from/to, subject, text, date range, flags, cursor | Bounded matching headers; no hidden folders | mail.read |
| get_message | message_id, body option | Headers, normalized plain text, attachment metadata | mail.read |
| get_thread | message_id, cursor | Permitted related messages; best-effort references within scope | mail.read |
| list_attachments | message_id | Part IDs, filename, MIME, size | mail.read |
| extract_attachment_text | message_id, part_id | Bounded plain text for allowlisted text types | mail.read + attachment enable |
| download_attachment | message_id, part_id | Authenticated MCP resource or protected short-lived download mechanism | mail.read + attachment enable |
| list_identities | none | Available sender identities for account | mail.read or mail.write |
| create_draft | identity, to/cc/bcc, subject, text | Saved ordinary IMAP draft reference | mail.write |
| reply_draft | message_id, reply_all, text, identity | Saved draft with appropriate threading headers | mail.write + mail.read |
| forward_draft | message_id, to, text, identity | Saved forward draft | mail.write + mail.read |
| update_draft | draft_id, permitted fields | Updated draft, conflict/error if stale | mail.write |
| send_draft | draft_id | Submission status, no automatic retry on ambiguous delivery | mail.send + mail.write |
| set_message_flags | bounded message_ids, add/remove flags | Per-message results; allow standard flags only | mail.write |
| move_messages | bounded message_ids, destination | Per-message results and new reference if known | mail.write |
| trash_messages | bounded message_ids | Move to configured, permitted Trash | mail.write |
| create_folder | parent/name | New folder ID, no implicit grant expansion | folders.write |
| rename_folder | folder_id, name | Renamed folder, safe policy handling | folders.write |
| move_folder | folder_id, parent | Updated location, safe policy handling | folders.write |
| list_contacts | cursor, limit | Personal address book entries | contacts.read |
| search_contacts | query, cursor | Matching contacts | contacts.read |
| get_contact | contact_id | Permitted contact fields | contacts.read |
| save_contact | optional id, name, addresses, phone etc. | Create or update personal contact | contacts.write |
| delete_contact | contact_id | Explicit single-contact deletion | contacts.write |

For attachment downloads prefer flow that rechecks authorization at retrieval rather than publicly accessible bearer links. Never embed credentials in URLs. If client does not support resource fetching, document supported alternatives and test a protected link that requires authorization; do not weaken access for convenience. Serve content as attachment with sanitized filename; text extraction only bounded safe text formats (e.g. text/plain, text/csv); no PDF/OCR/archive execution, external fetch or arbitrary file path. Use MIME type/size validation and no recursive decompression.

Threading: use IMAP THREAD if safe/available, or bounded Message-ID/In-Reply-To/References retrieval through permitted folders; no global indexing. Acknowledge incomplete thread when results are restricted; never distinguish whether hidden matches exist. Search only valid fields using native backend capabilities; escape backend syntax.

## 6. Configuration specification

Provide `config.inc.php.dist` following Roundcube plugin conventions, safe example values, comments on required keys, and install documentation. Names below are the intended `roundcube_mcp_*` settings; refine once in R03 rather than configure duplicate aliases. Fail closed if invalid/missing. Secrets read from environment or permission-restricted file outside web root; config sample never contains real secrets. No mandatory Redis, external DB, AI API key or separate web server.

| Key suffix | Type / suggested default | Notes |
|---|---|---|
| enabled | bool false | Admin kill switch; default plugin inert |
| public_base_url | string unset | Required HTTPS origin/path for production OAuth; explicit reverse proxy setup |
| read_only | bool true | Deny all write/send even if old grants permit |
| allow_send | bool false | Independent send control |
| allow_attachments | bool false | Optional user/admin enable for extraction/download |
| allow_contacts | bool true | Contacts scoped separately; optional admin disable |
| credential_key_file | path unset | Required protected key for stored credentials; validate ownership/permissions |
| oauth_key_dir | path unset if library needs keys | Dedicated key material, not in plugin/web root |
| access_token_ttl | int 900 seconds | Short-lived access token |
| refresh_token_ttl | int 30 days | Rotate; revoke on reuse where library supports |
| authorization_code_ttl | int 120 seconds | Single use, S256 PKCE |
| allowed_scopes | list of supported scopes | Admin ceiling, never grants automatically; read-only restricts writes |
| default_folders | empty selection | No automatic folder grant; consent explicitly selects |
| hidden_folders | list empty | Actual admin deny entries, cannot be overridden |
| send_limit_per_hour | int 10 | Per-user across all clients; zero denies |
| page_size_default / max | int 25 / 100 | Bound search/list/contact/folder response |
| max_batch_messages | int 25 | Bound mutations, no unlimited |
| max_body_bytes | int 262144 | Truncate visibly and safely, no silent overflow |
| max_attachment_bytes | int 5242880 | Small conservative default; also respect backend/PHP limits |
| max_attachment_text_bytes | int 131072 | Text extraction result bound |
| text_attachment_types | list text/plain, text/csv | Validated; no executable content |
| max_request_bytes | int 1048576 | Cap input before expensive parsing |
| request_timeout_seconds | int 30 | Apply network/operation bounded time |
| audit_retention_days | int 90 | Configurable metadata retention; disable plugin if audit can't enforce critical controls |
| trusted_proxies | list empty | Explicit allowlist only where server requires |

Other native settings (IMAP and SMTP hosts/ports/TLS, sent/drafts/trash/archive folders, DB DSN, address books, login/MFA) remain owned by Roundcube. Use and respect existing TLS verification; fail on invalid certificates; document how to configure a trusted internal CA rather than offering a casual disable-TLS switch. Optional debugging is off and sanitized. Document setting precedence, required extensions determined by dependency checks (at minimum PHP version, JSON/Sodium, PDO/DB driver, plus Roundcube requirements), key generation, URL rewriting, reverse proxy example and recommended file permissions.

User preferences and UI: enable/disable AI access, connection setup instructions and endpoint copy, choose folders and hidden folders, input/replace authorized backend credential if necessary, consent per client and scopes, show connected app and last-used time, revoke one/all, view recent metadata-only activity. Use existing Roundcube theme/forms/localization (initial English labels, no bespoke frontend). CSRF protect all state-changing browser actions; escape display including client names and folder labels. No secrets displayed after entry. Disable/revoke takes effect promptly, including refreshing and resource downloads.

## 7. First commit — complete repository scaffolding

Create the full planned directory/file manifest from this section in the first root commit, with safe minimal content and placeholders where implementation belongs to a later PR. Do not leave fake working code, empty invalid config, unverified action pins, fake generated locks, production route that returns sensitive data, or artificial successes. Include a prominently marked pre-release notice and current incomplete capabilities. Every placeholder notes its roadmap ID; use executable stubs that fail closed or throw a documented not-implemented error when invoked. All initial tests run and genuinely test scaffold validity. Generated files (locks, artifacts, package metadata) are only committed when generated and validated, not fake placeholders. Redis, Kubernetes, Terraform, frontend build system, own CLI client and extra services are deliberately absent.

The following is the intended tree (files may be renamed before root commit if required by real upstream conventions; record changes in issue R00). Maintain actual paths consistently.

```text
roundcube-mcp/
  AGENTS.md
  README.md
  LICENSE
  CHANGELOG.md
  CONTRIBUTING.md
  CODE_OF_CONDUCT.md
  SECURITY.md
  SUPPORT.md
  THIRD_PARTY_NOTICES.md
  .gitignore
  .gitattributes
  .editorconfig
  composer.json
  phpunit.xml.dist
  phpstan.neon.dist
  phpcs.xml.dist
  .pre-commit-config.yaml
  .markdownlint-cli2.yaml
  .yamllint.yml
  .shellcheckrc
  pyproject.toml                    # docs/dev tooling only, not runtime Python
  mkdocs.yml
  sonar-project.properties
  codecov.yml
  .coderabbit.yaml
  .github/
    copilot-instructions.md
    FUNDING.yml
    dependabot.yml
    release-drafter.yml
    labeler.yml                    # optional metadata only
    roadmap.yml                    # canonical issue manifest
    ISSUE_TEMPLATE/
      config.yml
      bug_report.yml
      feature_request.yml
      roadmap.yml
    PULL_REQUEST_TEMPLATE.md
    CODEOWNERS                     # only verified actual owner; no fake teams
    workflows/
      ci.yml
      dependency-review.yml
      security.yml
      docs.yml
      release-drafter.yml
      release.yml
      code-quality.yml
      scorecard.yml
      labeler.yml                  # enable only if genuinely useful
  config.inc.php.dist
  roundcube_mcp.php
  src/
    Mcp/Server.php
    Mcp/Tools.php
    Auth/Authorization.php
    Auth/GrantPolicy.php
    Auth/Credentials.php
    Storage/Repository.php
    Mail/MailService.php
    Mail/AttachmentService.php
    Mail/DraftService.php
    Mail/FolderService.php
    Contacts/ContactService.php
    Settings/SettingsController.php
    Audit/Activity.php
  localization/en_US.inc
  skins/elastic/templates/settings.html
  SQL/
    mysql.initial.sql
    postgres.initial.sql
    sqlite.initial.sql
    mysql/README.md
    postgres/README.md
    sqlite/README.md
  tests/
    bootstrap.php
    Unit/ScaffoldTest.php
    Unit/Auth/
    Unit/Mail/
    Unit/Contacts/
    Integration/README.md
    Integration/Fixtures/
    Integration/Auth/
    Integration/Mail/
    Integration/Contacts/
    Protocol/README.md
  dev/
    compose.yml
    Dockerfile
    README.md
    fixtures/
      README.md
      # only synthetic .eml and contacts generated/added in R02
  scripts/
    check.sh
    test-integration.sh
    package.sh
    release-verify.sh
    bootstrap-roadmap.sh
    check-roadmap.py
  docs/
    index.md
    installation.md
    configuration.md
    usage.md
    clients/codex.md
    clients/opencode.md
    clients/other.md
    tools.md
    security.md
    privacy.md
    troubleshooting.md
    upgrading.md
    release-notes.md
    roadmap.md
    development/architecture.md
    development/contributing.md
    development/testing.md
    development/releasing.md
```

For empty test directories use minimal README or .gitkeep; actual tests in subsequent PRs. SQL placeholder comments valid for target DB and do not perform fake migrations. Use verified plugin installer convention and package type (normally roundcube-plugin) in Composer, PHP >=8.2, PSR-4 for namespace, no fake maintainer details. Start with strictly necessary dev dependencies, valid matching constraints and generated `composer.lock` if appropriate for the packaged application/CI build; library/consumer resolution also separately tested. Include `uv.lock` generated from real docs dependencies when installed; choose uv for repeatable docs tooling, Python version supported by mkdocs ecosystem, not an unnecessarily strict Python 3.14 requirement. Never commit vendor/, .venv/, node_modules/, site/, logs, coverage, test caches, server secrets, real .eml or local configuration. Ensure any ignored fixtures exception is deliberate and synthetic.

Root README contains project purpose, build status, explicit pre-v1 warning, supported versions as targets not yet asserted, setup links, security reporting, licence, and feature matrix; badges only for actually configured checks. AGENTS.md contains concise execution rules: read this plan/roadmap, one issue per branch, dependencies, no direct main commits after bootstrap, commands, scope limits, testing, review/merge, no secrets or production email. Place this full plan at `docs/development/implementation-plan.md` as well on bootstrap and link it from AGENTS.md. Avoid copying private chat context.

## 8. Repository setup and GitHub governance

### 8.1 Bootstrap procedure

Execute interactively using an authenticated `gh` CLI and Git. Commands are illustrative, not a substitute for confirming repository identity or current API behaviour. Inspect the latest official CLI/API docs for fields and endpoint permissions. Record settings and checks without including secrets.

1. Check `gh auth status`, `gh api user --jq .login`, `git config user.name` and verified public Git author email. Do not print tokens or credentials. Verify active account is personal. Set `OWNER` to verified login and `REPO=roundcube-mcp`. Check whether the repository already exists; if it contains unrelated history, stop. If an empty intended repository exists, reuse it.
2. Create public GitHub repository without auto-generated README, licence, .gitignore, initial commit or branch. Enable issues and auto-merge. For example:
   ```sh
   gh repo create "$OWNER/roundcube-mcp" --public \
     --description "Open-source MCP server plugin for Roundcube webmail"
   git init -b main
   git remote add origin "https://github.com/$OWNER/roundcube-mcp.git"
   ```
   Choose local authenticated SSH remote instead if appropriate. Never embed PATs in origin URL.
3. Create label set, milestone(s), and **every** roadmap issue from §12 before or immediately as part of initial setup; GitHub may require an initial branch for some features, so seed pre-root when available or immediately post-root without treating setup as complete before issues exist. Each issue receives `roadmap`, type/area and milestone, deterministic title prefix such as `[R07] Mail read and search`, goal, scope/out-of-scope, dependencies, acceptance checklist, relevant file ownership, testing and deliverables. Use `gh issue create --repo "$OWNER/roundcube-mcp" --title ... --body-file ... --label roadmap,...`; use API for dependencies if supported. Store actual issue numbers/URLs in roadmap manifest; do not assume numbering. Avoid duplicates on rerun by finding deterministic IDs in existing issues.
4. Generate the scaffold in §7, actual MIT licence with verified copyright attribution, real `AGENTS.md`, complete roadmap manifest, safe workflow skeletons, initial docs, configuration placeholders and scaffold smoke test. Use an initial validated CI job and skeleton jobs for upcoming tasks. Avoid placeholder security scans which appear successful without scanning; explicitly distinguish not configured and not implemented. Include all required workflow files from first commit, but initially disable unimplemented deployment/release jobs behind explicit conditions or manual triggers.
5. Run local baseline checks; review `git diff --cached`, secret scan, validate files. The **first root commit must be the full scaffold**: `chore: bootstrap roundcube-mcp repository (refs #<R00>)`. Push once to `main`. This is the only direct main commit exception: GitHub cannot create a PR against a branch with no commit yet. Do not create a dummy initial commit or force push history. If initial issue numbers were unavailable, write roadmap IDs then populate actual numbers via R00 PR.
6. Verify first CI run, actual check names, branch and repository settings. Apply main protection with observed baseline required checks. Create R00 verification PR from `roadmap/r00-bootstrap-verification`: include actual issue map, verified settings checklist, clean-clone/CI observations, correct any bootstrap omissions and link original scaffold hash. Use `Closes #<R00>`. Merge only after review and checks. All later work follows one issue/branch/PR. Root exception does not allow bypass for any later change.
7. Enable GitHub-native security settings, Pages source, external services as described; if an app/secret requires owner action, record a concrete blocking checklist and continue independent work. Verify effective configuration after each change.

### 8.2 GitHub settings checklist

| Setting | Required policy |
|---|---|
| Visibility | Public |
| Default branch | main |
| Issues | Enabled |
| Discussions | Optional; disable until useful rather than create duplicate support channels |
| Wiki/projects | Wiki off (Pages is canonical); GitHub Projects optional, issues+milestones sufficient |
| Topics | roundcube, roundcube-plugin, mcp, model-context-protocol, imap, smtp, php, self-hosted |
| Website | Verified GitHub Pages URL after first deployment |
| Merge methods | Squash only; enable automatic merge; automatically delete merged branches |
| Workflow permissions | Default read-only, per-job elevation only; disable Actions creating/approving PRs unless a verified integration genuinely requires it |
| Fork PR workflows | Standard GitHub approval policy for untrusted contributors; no repo secrets on fork jobs |
| Security | Dependabot alerts and security updates, secret scanning and push protection where available, private vulnerability reporting; configure via account-supported settings |
| Main ruleset/branch protection | Require PR, baseline aggregate CI, conversation resolution, up-to-date branch before merging; dismiss stale formal approvals where used; prohibit force push and deletion; no routine bypass |
| Review before v1 | Independent review with durable PR evidence; CodeRabbit/Copilot optional, never require unavailable bot status |
| Review at/from v1 | Both CodeRabbit and Copilot completed review of current head required, findings addressed or justified; enforce through supported rules/checks and coordinator |
| Formal approvals | Use a distinct eligible reviewer if available; a solo owner cannot self-approve their own PR. Do not set impossible mandatory approval until reviewer capability exists. AI review comments are not automatically GitHub approvals |
| Tags | Protect release tags v* from accidental deletion/alteration; authorized release only, do not recreate published tags |
| Environments | github-pages restricted to main; release environment optional with owner authorization for publication |
| Funding | GitHub Sponsors only, `.github/FUNDING.yml` with verified account; if not enrolled yet keep valid commented placeholder and owner checklist |
| Automation | Dependabot/review bots cannot bypass CI or reviews; no merge solely because author is trusted |

Use GitHub rulesets if accessible, otherwise equivalent branch protection. Set required checks to actual names and sources after observing runs; never invent a check context. For solo development, the coordinator verifies independent reviewer evidence and enables auto-merge after all checks, unless a distinct eligible reviewer formal approval is enabled. Avoid approving a PR from its author's account, pretending agents have independent GitHub identities, or granting excessive permissions to review bots. Reverify actual repository state via API/UI; record in R00.

### 8.3 Labels and milestones

| Class | Labels |
|---|---|
| Mandatory | roadmap |
| Type | enhancement, bug, documentation, maintenance, security, dependencies |
| Area | area:core, area:auth, area:mail, area:contacts, area:ci, area:docs, area:release |
| Status | blocked, needs-review (prefer actual GitHub states over manually duplicating readiness) |
| Release Drafter | breaking, feature, fix, internal, skip-changelog |
| Optional | good first issue, help wanted (only use where genuinely suitable) |

Create milestones `0.1 – Read-only preview`, `0.2 – Full feature preview`, `1.0 – Stable parity`. All core issues created at setup, even later milestone. No arbitrary dates or issue assignments. Repo-local issue forms for bug, feature, roadmap; bug form requests sanitized versions, reproduction and expected/actual result; security issue form redirects to private reporting. PR template requires linked issue, scope, test commands/results, security/disclosure impact, documentation and release-note label, review checklist and current commit. CODEOWNERS names only real verified owner or maintainers; don't universally require owner review when author cannot self-approve.

Funding example only after verified handle:
```yaml
github: [VERIFIED_PERSONAL_GITHUB_HANDLE]
```
Do not commit a literal unverified handle. Sponsor link is not a licence or payment requirement. No paid feature tiers.

## 9. Development and merge workflow (OpenCode)

### 9.1 One issue per PR, parallel where genuinely independent

Use roadmap state and dependency edges to determine ready issues. Parallelization is development concurrency, not merging dependent untested code. Coordinator owns roadmap, cross-cutting contracts and integration order.

1. Read issue scope, dependencies, latest default branch, existing PRs and `AGENTS.md`. Claim with issue comment or assignment; avoid duplicate agent work.
2. Create independent branch `roadmap/rNN-short-name` from current main; use separate Git worktree for each concurrent task (e.g. `git worktree add ../roundcube-mcp-r07 -b roadmap/r07-read origin/main`). Avoid concurrent edits in same working tree. Use separate Compose project name and temporary DB/ports for concurrent tests.
3. Start narrow commits, add tests and docs for the feature, run relevant local checks plus aggregate checks before PR. Never implement dependent features just to make local tests green. If shared contract changes, explicitly coordinate and sequence PRs. No dependency stacking unless justified and coordinator ensures base merge first.
4. Open PR early as draft if useful, then ready after real tests. Title Conventional Commit style e.g. `feat(mail): add paginated search`. Body includes `Closes #<actual issue number>`, roadmap ID, acceptance checklist, changed files, independent review requirement, tests run and results, risks/limitations. Adjust release label. Use `gh pr create --base main --head ... --body-file ...` (verify auth and exact repo first).
5. Independent reviewer (separate review pass/agent if available, not author simply asserting success) inspects diff, acceptance criteria, relevant tests, security and compatibility. Record findings and reviewed head SHA in PR. Fix actionable issues and obtain updated review on changed head; resolve conversations after fixes or documented rationale. CodeRabbit/Copilot review policy below.
6. Refresh branch with main and rerun checks on current merge candidate. Verify latest head, required checks, all review evidence, no unresolved blocking discussions and dependent issues merged. Enable `gh pr merge <number> --squash --auto` only once these conditions hold; if auto-merge is unavailable because already mergeable, normal squash merge is allowed under the same criteria. Never use `--admin` to bypass. Cancel auto-merge on new unreviewed head where necessary; coordinator checks head before final merge.
7. Confirm merged, issue closed automatically by closing keyword, main tests passing, docs/state accurate. Remove worktree/prune. For blocked items, record reason and continue independent work. Do not close unfinished issues or merge a placeholder PR merely to mark a stage done.
8. Repeat until milestones complete. All security/dependency PRs use the same checks and review policy; automatic merge allowed for passing reviewed changes.

### 9.2 Review gates: CodeRabbit and Copilot

| Stage | Required review | Bot configuration |
|---|---|---|
| Bootstrap and 0.x | Independent review of every PR, CI/security green | CodeRabbit/Copilot may be enabled and requested; absence/no quota is not a blocker. Address real findings if reviews run |
| R15 v1.0 release readiness | Independent review plus **both** CodeRabbit and Copilot actual reviews of release-readiness PR/current relevant final changes; inspect open findings on core/security PRs | Enable/request both, verify completed review on the current SHA, turn on required review policy before release |
| v1.0 onward | Both review integrations and independent review, current head, findings resolved/justified, normal required CI | Automatic reviews/re-review on updates where supported; a skipped/failed/unavailable review blocks merge until resolved |

Configure CodeRabbit early using repo-local `.coderabbit.yaml` validated against actual installed app/current schema from its docs; choose stable supported schema, not copied stale examples. Enable incremental reviews on non-draft PRs targeting main if installed and authorized; provide concise instructions to prioritize security, OAuth/permission checks, compatibility, regression tests and minimal scope. Exclude generated lock/coverage artifacts from excessive commentary only if appropriate, not security-relevant code. No blanket auto-resolution or filter of serious findings. Check app permission scope restricted to this repo, default branch config and hosted settings. Optional status before v1; after v1 require genuine completion if provider check supports it. A check that says skipped/success is not sufficient on its own.

Configure GitHub Copilot through `.github/copilot-instructions.md`: project scope, PHP/Roundcube versions, no cross-account access, no unnecessary dependencies, no false review or test claims, verify auth checks and tests. Request actual Copilot code review on PR or enable automatic code-review rules and re-review of new pushes where available. Copilot availability/licence and approval capability depend on account and plan. By default a Copilot review comment does not satisfy required formal approval. Do not assume Copilot licence, GitHub App or GitHub Actions token can complete an approval. If authorized feature permits formal approval, use only as configured and verified.

At R15 validate how to enforce review requirement in this repository: use supported CodeRabbit status and Copilot rules where they prove completion, plus coordinator check of current-head evidence. If native settings cannot enforce both actual completed reviews, document this limitation (auto-review request ≠ completed review), use an explicit pre-merge coordinator checklist, and do not enable unattended auto-merge without those verified results. Prefer native controls rather than adding a custom bot service; if a minimal trusted metadata-only gate is essential, separately scope it within R15, never execute PR code with elevated token or rely on author-editable labels. If either integration cannot run due to account permissions, plan/quota or service availability, ask owner at release gate; pre-v1 development is not held up. Do not claim v1.0 gate passed without both.

Review checklist: changes match issue, no extra features, auth scopes and user ownership checked at execution, all source/destinations filtered, secrets never disclosed, no raw remote host/URL/path, no destructive implicit change, tests meaningful, safe failure, honest docs, dependency/licence changes reviewed. Reviewer records highest priority findings and their disposition.

## 10. Quality, tests and automation

### 10.1 Local developer workflow

Use PHP ecosystem rather than introducing another language for runtime. Provide a small repeatable script or Composer aliases so developers use the same commands locally and in CI.

| Command/area | Tool and gate |
|---|---|
| Install | composer install; verify supported PHP, required extensions |
| Manifest | composer validate --strict; composer audit (including transitive advisories) |
| Syntax | php -l on all authored PHP files; not vendor |
| Style | PHP_CodeSniffer using PSR-12, targeted Roundcube entrypoint exceptions only; optional phpcbf fix |
| Static analysis | PHPStan with version-compatible RC stubs; start practical level, raise to high/level 8 where feasible, no broad blanket ignores; document targeted legacy boundaries |
| Unit | PHPUnit compatible with PHP 8.2; assertions for policy, schemas, errors and services |
| Integration | Docker Compose fixture Roundcube/Dovecot/SMTP sink and DB; `scripts/test-integration.sh` |
| Coverage | PHPUnit Clover output for Codecov/Sonar; target >=80% line overall once core implemented, with strong branch coverage of auth and privacy; report actual values, no artificial exclusions |
| Docs | uv sync --locked (after real lock), uv run mkdocs build --strict |
| Hooks | prek install, prek run --all-files, use compatible versions and pinned hook revisions |
| Config/workflows | actionlint, yamllint, Markdown lint, JSON validation, shellcheck (and consistent shell formatting); optional ruff/pytest for actual Python scripts only |
| Secret scan | Gitleaks or equivalent verified scanner; synthetic fixtures only |
| Package | scripts/package.sh then scripts/release-verify.sh |

Composer scripts: `lint`, `analyse`, `test`, `test:coverage` (names checked against Composer conventions); `scripts/check.sh` runs baseline commands and exits nonzero on failure. PHPStan baseline only for verified unavoidable native API gap, never new plugin security code. Do not add Psalm on top of PHPStan or Python lint packages unless used; if `check-roadmap.py` exists use Python standard library and ruff if desired. `.pre-commit-config.yaml` for fast checks (trailing whitespace, newline, common format/merge conflicts, PHP style/syntax as practical, secrets); heavy integration and coverage in CI. Use .editorconfig UTF-8, LF, consistent indentation. Document vim/zsh usage without requiring a particular editor or shell for contributors. No generated lock content until dependency tooling run.

### 10.2 Integration environment

Docker Compose for development/tests only: pinned tested versions of Roundcube 1.6 or 1.7, Dovecot or equivalent real IMAP server, local SMTP sink (e.g. Mailpit), one of MariaDB/PostgreSQL/SQLite per job, no real outbound mail. Test two synthetic users A/B with distinct fixtures, different private folder names, allowed/unallowed folders including nested folder, non-ASCII subjects, sentinel medical-like fictional placeholder text, attachments, threads, contacts, send identity and common special folders. SMTP sink must receive exact test message; no delivery beyond the test network. Stub only where unit tests require it, not as substitute for real IMAP/MCP integration.

Test minimum PHP 8.2 and additional current supported PHP releases (8.3, 8.4, 8.5 if Roundcube/SDK compatible); use upstream patch versions actually verified. Do not imply every PHP 8.x version is supported. Run representative matrix PRs (both Roundcube lines, PHP minimum and representative newer PHP, one SQL backend), then fuller scheduled/release matrix covering all supported DBs and versions. Record explicit tested combinations and known unsupported combinations. Use matrix exclusions only with documented upstream evidence. Test migration initial install, upgrade, uninstall/config disable, restore/reinstall, and normal webmail after plugin enabled.

| Test category | Minimum proof |
|---|---|
| MCP | initialize/version negotiation, tools/list, tools/call, JSON/schema errors, unknown methods, response limits, authentication required, client connection |
| Auth | valid PKCE S256, exact redirect, bad code/verifier, replay, expiry, wrong audience, revoked grant/access/refresh, user disabled, scope mismatch, cross-user IDs |
| Web settings | consent tied to authenticated user, CSRF, output escaping, settings enable/disable, separate sending scope, revoke one/all |
| Mail | list/search filters, cursor bounds, Unicode/MIME, read without Seen, UIDVALIDITY change, hidden folder inaccessible through all operations |
| Attachments | safe text and blocked binary extraction; oversized, malformed parts, hostile name, protected downloads and revocation |
| Drafts/send | saved IMAP draft viewable in Roundcube; reply/forward header behaviour; send off/default, approved send, allowed identity, hourly cap across apps, ambiguous SMTP response no retry |
| Mutations | permission denied by default, flags, move/Trash/archive, partial failure, dest scope, folder rename/move exclusion, no expunge |
| Contacts | per-user CRUD, invalid ID and fields, no global/shared contacts |
| Security | no hidden-folder existence/count leak, access across users, no secret logging, header injection, origin/host spoof, path/URL injection, untrusted HTML/attachments, MIME and request bounds |
| Compatibility | native UI continues to work, migrations and database portability, install archive and Composer from clean environment |

Security tests use synthetic sentinel credentials/content to assert they do not appear in logs/responses where hidden. No real personal information. Use official MCP conformance suite if maintained and compatible; smoke with actual Codex authorization and tools using synthetic staging environment. Do not claim client compatibility solely from raw HTTP tests.

### 10.3 GitHub Actions workflow design

Use workflow files from scaffold. Pin external actions to verified full commit SHAs with version comments; resolve at implementation, never invent SHA or assume action versions. Set global default `permissions: contents: read`, narrowly elevate job-specific permissions; set timeouts, bounded concurrency (`ci-${{ github.event.pull_request.number || github.ref }}` cancel superseded PR), avoid execution via untrusted interpolation in shell. Cache verified dependency paths keyed by lockfile, not tokens or real mail. No broad write token, no secrets in fork pull requests. No `pull_request_target` executing untrusted checkout/scripts. Use shell env for event inputs and validate. Upload minimal sanitized artifacts; short retention. Check action provenance and third-party licence. Do not make optional integration checks required until configured and reliably produced.

| File | Triggers | Main jobs / permissions |
|---|---|---|
| ci.yml | pull_request, push main, workflow_dispatch; schedule extended matrix as useful | PHP lint/style/static/unit; integration representative matrix; docs strict build; config/workflow checks; always-run aggregate `CI / gate` fails if required jobs fail/cancel/unexpected skip |
| dependency-review.yml | pull_request | Native dependency review policy, fail for high/critical and disallowed licences; no unknown fake successful result; read permissions |
| security.yml | PR, main, scheduled | Secret scanning, Composer audit, supported PHP static/security scanner if appropriate (CodeQL PHP availability verify, do not add unsupported language); security-events:write only trusted SARIF upload |
| docs.yml | PR build if not duplicated in CI, main, manual | MkDocs strict build; main deploy using Pages artifact; pages:write/id-token:write only deploy |
| release-drafter.yml | trusted merges/push to main | Update draft release and changelog from PR labels; contents:write only this job; never publish automatically |
| release.yml | authorized manual dispatch or protected version tag | Build, fresh-install tests, checksums, SBOM, artifact provenance, published version only after release decision; contents:write/id-token:write/attestations:write where required |
| code-quality.yml | PR and push main when supported | Codecov coverage, SonarQube Cloud scanner; trusted secret-bearing jobs only; fork gets local equivalent, no fake reports |
| scorecard.yml | trusted main/schedule/manual | OpenSSF Scorecard least-privilege; publish SARIF if supported, no untrusted code with write token |
| labeler.yml | optional metadata-only PR event | Apply area labels based on paths; no PR-code checkout with write token. Do not enable if unnecessary |

Exact aggregate check context obtained from observed actual GitHub run. Required gate covers every mandatory core unit/static/style/integration/docs/security job; dependency review/security may be independent required checks if reliably present on every relevant PR. Avoid path filters on required workflows that prevent a check from being reported. For intentionally skipped extended matrix jobs distinguish planned schedule-only from unexpected skipped mandatory work. During scaffold PRs only real baseline tests required; as runtime features land expand gates, no production release if required security checks not actually run. Verify fork PR checks work and no secrets required by mandatory baseline. For external hosted providers unavailable on fork events rely on equivalent local analysis and verify trusted main/release scan; do not mark a missing scanner as passed.

### 10.4 Dependabot and security services

- `.github/dependabot.yml`: Composer root and GitHub Actions, plus pip/uv docs ecosystem only if currently supported and applicable; optional Docker images if pinned in dev Dockerfile. Weekly grouped routine version updates within compatible major versions; group PHP dependencies where tested together; security updates separate unless safe native grouping. Labels dependencies/maintenance, limit open PRs, target main. Explicitly enable Dependabot alerts and security updates in repo settings. All PRs use same review and CI policy (including security).
- GitHub dependency review: dependency diff on every PR where supported, meaningful severity/approved licence policy. Composer audit runs regardless of availability. Configure private security reporting, SECURITY.md supported versions once released, response targets best-effort, no promise of round-the-clock response. Enable secret scanning/push protection; do not test with real credentials.
- Codecov: upload actual Clover coverage, configure project and patch thresholds appropriate to stage (aim 80% project, avoid regression, aim >=90% changed lines for auth/policy), OIDC or supported tokenless mechanism for public repo if available; otherwise scoped CODECOV_TOKEN in repo secret. Use verified current uploader, check fork constraints and protect upload-bearing jobs. `codecov.yml` describes coverage paths; do not exclude hard code to improve metrics.
- SonarQube Cloud (SonarCloud): authorize GitHub App/import the public personal repository, choose actual organization/project key from service, set `SONAR_TOKEN` via repo secret only if required. `sonar-project.properties` includes sources excluding vendor/tests from production metrics, tests paths, PHP coverage Clover, no fake org/project key. Use explicit analysis of genuine branches/PRs and quality gate on new code; no new high-severity issues, security hotspots reviewed, no unnecessary duplication, coverage goal. If unavailable, keep PHPStan/PHPUnit and document blocker; before v1 ensure actual public project and quality gate evidence.
- OpenSSF Scorecard: use official action on trusted default branch/scheduled, least privilege and documented conditions for public scorecard publication. Address practical findings, document remaining tradeoffs; score is signal, not arbitrary target forcing extra infrastructure. Do not expose any repo secret.
- CodeRabbit and Copilot as §9.2; neither mandatory before v1.
- Optional badges (CI, coverage, quality gate, Scorecard, licence, release) only once real URLs and actual checks exist. No badges for unconfigured providers.
- Funding: GitHub Sponsors handle and support docs; no pledge goals invented, no other payment platforms without request.

## 11. Documentation and distribution

### 11.1 GitHub Pages

MkDocs Material with concise navigation: Home, Installation, Configuration, Usage, Clients, Tool reference, Privacy/security, Troubleshooting, Upgrading, Releases/Roadmap, Development. Use a clean theme, native Material defaults; no custom frontend or analytics/cookies. Add accessible headings, searchable docs, clear examples and actual tested settings. Include a warning not to expose config/private plugin directory or use live mail for testing.

`mkdocs.yml`: `site_name: Roundcube MCP`, repo_url and site_url with verified personal owner/repository; theme: material; explicit nav, strict build, actual files. Use `pyproject.toml` and real uv lock for docs deps; build `uv run mkdocs build --strict`. Configure GitHub Pages source to GitHub Actions. PRs build only, no public deployment. On main, build static site, use official configure-pages/upload-pages-artifact/deploy-pages workflow, `github-pages` environment, deployment restricted to main and appropriate pages/id-token permissions. Do not publish artifacts containing config files, example secrets or fixture content. Confirm URL and link repo website. No custom domain requested. Keep current docs aligned with released features; distinguish development/preview sections before release. Versioned Git tags/releases provide immutable corresponding docs source. Use simple release-specific documentation snapshot/link if useful; do not introduce versioning service merely for v1.0.

Installation doc includes requirements and verified support table, backup, Composer/package and ZIP method, install path, Roundcube plugins array, database migration, config values/key generation, route configuration examples appropriate to existing Apache/Nginx/RC document root layout, HTTPS/proxy settings, safe first connection, disable/uninstall and recovery. Test examples with disposable install. Do not instruct chmod 777 or TLS verification bypass. Codex doc verifies actual remote URL config, OAuth login/consent and use command against current official docs and tested client; provide generic placeholders, never real credentials. OpenCode docs similarly. Client page distinguishes native remote OAuth from stdio and local-only limitations.

Privacy page explicitly explains folder controls, local storage vs returned client content, app-specific permissions, read-only mode, send cap, prompt injection risks from email, revocation, and safe use with medical/private content. Document current **lack** of automatic classification. Tool reference lists inputs, limits, scopes, side effects, error examples and client compatibility; generate mechanically from actual schemas if readily available without adding a generator framework.

### 11.2 Packaging and releases

- Use Composer package name `<verified-vendor>/roundcube-mcp` and Roundcube installer type/metadata confirmed against official plugin installer. Folder name remains `roundcube_mcp`; verify installation path and autoloading in a clean Roundcube. Never assume Packagist namespace availability; check and obtain owner authorization if required. Publish source public, no proprietary code.
- SemVer: 0.x previews, v1.0.0 when parity/test/security/review gates pass. Conventional commit/squash titles, Release Drafter config categories and labels, actual changelog. Keep version metadata single source where feasible (tags/Composer release metadata); no inconsistent manual version fields. Do not auto publish on every main push.
- ZIP asset named `roundcube-mcp-vX.Y.Z.zip` with correct install directory, plugin runtime, languages/templates, SQL, safe example config, README/licence/notices, necessary runtime dependencies or clearly supported install mechanism; not dev fixtures, tests, local .env, build caches, coverage, Git history or keys. Prefer release ZIP that can be installed without user having to assemble dependencies, while ensuring Composer coexistence; validate archive from fresh real Roundcube. Include SHA256SUMS and dependency SBOM (SPDX or CycloneDX using maintained generator appropriate for PHP/Composer). Verify contents and ZIP path safety, deterministic archive where practical.
- Release build from protected verified commit/tag; choose exact action versions and permissions, generate GitHub artifact attestations (provenance) if available for public repo, verify using official `gh attestation verify` or supported mechanism. Attestation is provenance, not claim of absence of security flaws. Provide checksum verification instructions. If unavailable record blocker and substitute only with owner's approval. No signs using secret key committed to repository.
- Test Composer installation from published/tagged source and ZIP against supported 1.6/1.7 combinations; test migration and normal basic operations. Validate licence notices and reproducible dependency installation. Preserve prior immutable assets and tags; correct defects with new patch releases.
- Packagist submission and update webhook/app only after authorization and namespace verification; never commit webhook token. README installation command uses confirmed package name. Release notes list features, changes, known limitations, upgrade and rollback, supported versions. Release Drafter prepares draft only until owner approves release publication.
- Upgrade: backup Roundcube config, DB and protected key material; install compatible code, run migrations, validate grants and read-only defaults, check normal mail, rollback code and DB together if necessary. Uninstall: disable plugin immediately, revoke grants, remove credentials/key if dedicated, optionally purge plugin tables via documented owner-directed command; never delete underlying mail/contacts. Preserve data needed to recover until explicit purge.

## 12. Canonical roadmap — create every issue during bootstrap

Seed all 16 issues below at setup. Each issue has a narrow deliverable and definition of done. The roadmap manifest `.github/roadmap.yml` contains ID, title, milestone, prerequisites, area/type labels, issue number/URL, and short acceptance criteria. Generate issue bodies from this section, not from generic empty templates. Native issue dependencies can be added if available, otherwise explicit actual issue links in body suffice. Check graph cycle-free and issue map complete via a small script; no custom project management service. R00 owns the manifest and issue map; update GitHub status naturally through issue/PR state rather than constantly merging status-file-only PRs.

| ID | Issue title | Depends on | Milestone | Area |
|---|---|---|---|---|
| R00 | Bootstrap full scaffold and verify repository settings | — | 0.1 | ci |
| R01 | Establish developer tooling, CI and GitHub quality integrations | R00 | 0.1 | ci |
| R02 | Build synthetic Roundcube integration test environment | R00 | 0.1 | core |
| R03 | Validate plugin architecture, configuration and compatibility | R00, R02 | 0.1 | core |
| R04 | Implement MCP transport, OAuth and grant persistence | R03, R01 | 0.1 | auth |
| R05 | Implement account credentials, scope and folder authorization | R04, R02 | 0.1 | auth |
| R06 | Implement native settings, consent, revocation and activity | R05 | 0.1 | auth |
| R07 | Implement read-only mailbox tools and Codex integration | R05 | 0.1 | mail |
| R08 | Implement attachment access | R07 | 0.2 | mail |
| R09 | Implement drafts, replies, forwarding and controlled send | R07, R06 | 0.2 | mail |
| R10 | Implement message and folder management | R07 | 0.2 | mail |
| R11 | Implement personal contacts tools | R05 | 0.2 | contacts |
| R12 | Implement documentation and GitHub Pages | R00, R01 | 0.1 | docs |
| R13 | Implement package, release and install verification | R03, R01 | 0.2 | release |
| R14 | Verify complete parity, security and compatibility | R06, R08, R09, R10, R11, R12, R13 | 1.0 | core |
| R15 | Complete v1.0 readiness and mandatory review integrations | R14, R01 | 1.0 | release |

All carry `roadmap`, `area:<area>`, and appropriate type (maintenance for R00/R01/R02, documentation for R12, security plus enhancement for auth, enhancement for features, maintenance for release). Assign real issue numbers at bootstrap. Add issue body sections: Goal; Deliverables; Depends on; Out of scope; Tests; Acceptance checklist; Review notes; File ownership. Use actual native dependencies where supported.

### R00 — Bootstrap full scaffold and verify repository settings

**Goal:** reproducible public repository with complete initial scaffold, MIT licence and all open roadmap issues.

- [ ] Verified personal owner, public repository, main, actual copyright attribution, README pre-release notice, complete tree in first root commit.
- [ ] All R00–R15 issues created with roadmap, area/type, milestone and dependency links; manifest with correct numbers, no duplicates.
- [ ] Valid safe configuration examples, workflow skeletons, bootstrap tests, AGENTS.md, issue/PR templates, initial docs, review config including CodeRabbit and Copilot, funding placeholder or actual verified sponsor handle.
- [ ] Baseline CI verified on real GitHub run; repository settings, security settings and observed main rules verified. Document absent/blocked external integrations; do not falsely mark configured.
- [ ] Root commit direct-main exception recorded, separate R00 PR closes R00 after verification and review; no direct main commits subsequently.

**Tests:** clean clone, Composer/format/config validation, initial CI, manifest count and DAG, no secrets/implied implemented features. **Owns:** root scaffold, initial GitHub settings and manifest. Do not implement mail functionality.

### R01 — Establish developer tooling, CI and GitHub quality integrations

**Goal:** repeatable checks and actual GitHub automation, not merely YAML files.

- [ ] Composer dev tools, generated lock as applicable, PHP 8.2-compatible PHPUnit, PHPStan, PHPCS, prek and action/config/Markdown/shell checks; documented commands.
- [ ] Actual CI with stable aggregate, test job reporting, workflows security permissions, concurrency, action SHA pins, safe fork path, Composer audit, secret scan and dependency review.
- [ ] Configure Dependabot, security alerts/reporting, Codecov, SonarQube Cloud, Scorecard, Release Drafter and verified funding; record authorization dependencies and safe placeholders if owner action needed.
- [ ] CodeRabbit/Copilot config present, optional review request/actual review if authorized pre-v1; neither status required pre-v1. Recorded current availability and how to enable both at R15.
- [ ] Document which checks are required now and which become release gates. No unimplemented tests reported as security success.

**Tests:** local check script; workflow/actionlint; test job failure deliberately in local/draft context and confirm gate fails, fork/PR/main trigger validation, initial external service reports if authorized. **Owns:** workflows except Pages/release coordination, tooling root files, provider config and review settings. Coordinate R02 integration job requirements; R12/R13 own their specific workflows.

### R02 — Build synthetic Roundcube integration test environment

**Goal:** inexpensive repeatable tests using actual supported RC and standard protocols.

- [ ] Compose development setup with isolated Roundcube, IMAP and SMTP sink, supported DB options, fixture accounts A/B, synthetic messages/threads/attachments/contacts.
- [ ] Automated start/seed/test/stop with bounded health wait, no production mail or live SMTP, reproducible version selection, separate project name for concurrent worktrees.
- [ ] Test both Roundcube lines and PHP min, record actual image/extension choices; schema/backend combinations described.
- [ ] Fixture privacy sentinel and intended folder policy can support negative tests. Environment reset does not touch host/real Roundcube data.

**Tests:** boot, login two accounts, native read/send-to-sink, persistence/reset, test runner smoke. **Owns:** dev/, integration fixture/setup and runner; coordinate CI matrix with R01. No user-facing plugin feature.

### R03 — Validate plugin architecture, configuration and compatibility

**Goal:** prove lightweight native Roundcube approach before committing to implementation.

- [ ] Real plugin entrypoint/discovery hooked correctly in 1.6/1.7, settings and DB bootstrap, safe isolated MCP request route and protected file layout.
- [ ] Choose maintained MCP and OAuth dependencies after actual PHP 8.2/RC Composer resolution, verify upstream protocol/auth support and licence compatibility; short architecture record with evidence.
- [ ] Config loading/validation with disabled/read-only defaults, explicit trusted origin/HTTPS, bounded settings; example aligned to actual Roundcube plugin conventions.
- [ ] Initial DB migration structure and compatible native storage/contacts/SMTP proof using synthetic context; no reliance on active browser cookie for MCP. If impossible, block dependent issues and report architecture limitation.
- [ ] Confirm install directory/type conventions and protected file access.

**Tests:** config default negative tests, actual plugin load on both versions, no unintended side effects in native webmail, private files denied, dependency resolution and licensing review. **Owns:** entry file, composer runtime dependencies, config, architecture doc/migration conventions. R04/R05 implement real auth/storage afterward.

### R04 — Implement MCP transport, OAuth and grant persistence

**Goal:** standard authenticated service with maintained libraries and simple persistence.

- [ ] Standard routes/discovery, actual streamable HTTP negotiation, tool registry and structured error handling; no real mail tools until R05/R07.
- [ ] Explicit client registration or minimum standardized discovery/registration required by tested Codex, native login/consent protocol, S256 PKCE, audience/scopes, token refresh/rotation/revocation.
- [ ] Migrations for client/grant/token storage in all supported DB engines, hashed secrets or library-secured token records, parameterized SQL and per-request grant validation; no cookie-only MCP access.
- [ ] Validated redirect/host/origin and request bounds, no broad CORS or credential URLs.
- [ ] OAuth login/refresh/revocation path test using synthetic users; integration handles disabled/missing configuration safely.

**Tests:** protocol initialize/list/call with harmless test-only handler; PKCE negative, redirect mismatch, wrong audience, expired/revoked tokens, replay, no auth, migrations. **Owns:** src/Mcp, Auth/Authorization, OAuth storage migrations/repository. R06 adds final UI to consent hooks; no public plaintext-token shortcut.

### R05 — Implement account credentials, scope and folder authorization

**Goal:** mandatory authorization boundary for all tools.

- [ ] Explicit backend credential enrollment using authorized user/account, encryption key outside DB/web root, native Roundcube backend connection, no browser cookie/password scraping.
- [ ] Central grant policy: admin and user enablement, read-only default, scope and account binding, explicit allowed/hidden folders, operation limits, deny unknown contexts. Data model and migrations as needed.
- [ ] Validate folder IDs and source/destination, prevent hidden enumeration and cross-user reads/writes; include backend identity binding and sanitized errors.
- [ ] Credential failure/replacement/disable revokes or reauthorizes safely. Native connection tests prove no implicit Seen changes in read path.
- [ ] Expose narrow policy/service API for R06/R07/R11; fail closed when feature placeholder invoked.

**Tests:** synthetic A/B isolation, encrypt/decrypt/tamper/missing key, revoked/disabled grant and forbidden scope, hidden nested folder, stale/cross-user ID, TLS verification. **Owns:** Auth/GrantPolicy, Credentials, core policy DB changes and small backend boundary. Publish contract before parallel consumers.

### R06 — Implement native settings, consent, revocation and activity

**Goal:** end-user control equivalent to public paid feature description.

- [ ] Native settings page in Roundcube, user enable, explicit credential enrollment, app-specific consent with selected scopes/folders and sending off, no password display.
- [ ] Connected app list, last used, revoke one/all or disable access, hidden folder controls, metadata-only activity view and retention/purge.
- [ ] CSRF and escaped native UI, authenticated per-user access, configurable send ceiling and global read-only enforcement surfaced clearly. No custom frontend.
- [ ] Document behavior for existing active client tokens and how to reconnect after revocation.

**Tests:** consent/login flow, CSRF, escaped folder/client strings, A cannot view/revoke B, disable and revoke take immediate effect, audit no body/subject/recipient/token, retention. **Owns:** Settings, Audit, templates/localization and associated user/activity migrations. Coordinate with R05 and R09 on policy/rate limit contract.

### R07 — Implement read-only mailbox tools and Codex integration

**Goal:** first useful preview: connect Codex to a restricted mailbox.

- [ ] list_folders, get_folder_status, list_messages, search_messages, get_message, get_thread, list_identities with bounded schemas and grant enforcement.
- [ ] Sender/recipient/subject/date/flags/text query via native backend, cursor/pagination, stable IDs with UIDVALIDITY, MIME plaintext normalization, thread lookup within scope.
- [ ] No implicit Seen changes, no excluded-folder data/count/names, no cross-user results; sanitized errors and untrusted content annotations.
- [ ] Actual remote Codex OAuth connection with synthetic mailbox; record current client/protocol and test commands, validate docs. Other compatible client smoke if available.
- [ ] Keep production admin enable opt-in and default read-only; preview warns incomplete feature set.

**Tests:** actual IMAP, multi-user/folder canaries, queries/results, flags unchanged, Unicode/MIME, stale UID, cursor, thread hidden results, unauthorized calls and read-only tool visibility. **Owns:** MailService, read subset of FolderService, read tool definitions, client/tool docs for this scope. Coordinate common registry changes; minimal PHP interface not duplicated.

### R08 — Implement attachment access

**Goal:** real attachment metadata, safe bounded text extraction and authenticated download.

- [ ] list_attachments, extract_attachment_text, download_attachment; grants and attachment enablement, content type/size limits, correct part ownership and protected download.
- [ ] No external content fetching, active HTML/script, arbitrary path, archive expansion, public bearer link or hidden/cross-account part access.
- [ ] Tool docs expose supported text types and client download limitations.

**Tests:** ordinary text attachment, binary download, MIME spoof/oversize/hostile filename, invalid part, excluded folder, revoked grant and cross-user access. **Owns:** AttachmentService, attachment registry/docs/tests. No OCR, document converter or scanning service.

### R09 — Implement drafts, replies, forwarding and controlled send

**Goal:** normal editable Roundcube drafts with separately authorized safe sending.

- [ ] create_draft, reply_draft, forward_draft, update_draft, send_draft; drafts live in IMAP Drafts and native Roundcube can open/edit them. Standard reply/thread headers, no raw SMTP arguments.
- [ ] Validate configured identity and recipients, send permission/admin switch, per-user hourly atomic rate limit across multiple apps and safe retry/ambiguity handling; no hidden source message/body.
- [ ] Native SMTP sink verified, Sent handling according to Roundcube/backend configuration, explicit partial failure message if Sent copy fails. No implicit sending in draft creation.
- [ ] Explain client should ask confirmation, explicit send consent is core boundary, leave disabled for manual-only sending. No new mandatory per-send approval framework.

**Tests:** draft visibility/update/reply/forward, default send deny, missing scope, invalid From/recipient/header injection, hourly cap concurrency and repeated send, simulated SMTP/Sent failures, no unexpected delivery. **Owns:** DraftService, draft/send rate bookkeeping and registry/docs/tests; coordinated R06 policy/audit. No automatic replies.

### R10 — Implement message and folder management

**Goal:** organize mailbox while respecting boundaries and native special folders.

- [ ] set_message_flags, move_messages, trash_messages, create_folder, rename_folder, move_folder; archive via move to configured allowed folder.
- [ ] Validate source/destinations, grant separation, per-item error/partial outcome, standard flags, bounded batches and native folder delimiters, safe hidden-policy updates/invalidation on folder moves.
- [ ] Never permanent delete, expunge unrelated mail or automatically broaden access. Explicitly reject unavailable capabilities.

**Tests:** mark read/unread, flags, move/Trash/archive, invalid destination, nested folder rename/move, hidden source/dest, cross-user refs, partial backend failures and no expunge. **Owns:** FolderService write operations and MailService write methods/registry docs and tests. Coordinate registry with R08/R09; if same file conflicts, serialize final integration commits only.

### R11 — Implement personal contacts tools

**Goal:** contact parity using native per-user address book.

- [ ] list_contacts, search_contacts, get_contact, save_contact add/edit and delete_contact single entry, scope and account isolation.
- [ ] Native supported personal address book only, no access to global/directory/shared contacts by default; validate name/email/phone, bounded pagination and errors.
- [ ] Document irreversible contact deletion and client confirmation recommendation; no bulk delete or contact synchronization.

**Tests:** CRUD in Roundcube and MCP, Unicode, search/pagination, denied writes, another user's ID, malformed fields, global store denied. **Owns:** ContactService, contact tools/docs/tests. Independent of mail reads once common auth API merged.

### R12 — Implement documentation and GitHub Pages

**Goal:** useful public developer and user documentation from early preview.

- [ ] MkDocs Material, real dependency lock, full navigation and strict build; docs workflow authorized main deploy, PR build only, Pages source and actual site URL verified.
- [ ] Installation/configuration/security/privacy/client/tool/upgrade docs accurately distinguish planned vs implemented. Initial setup/architecture sections link roadmap and clearly mark preview.
- [ ] Contribution and security reporting guide, release process, verified badge URLs and optional verified Sponsors funding; no fake links or credentials.
- [ ] As each implementation PR merges, owner of that PR updates its own related docs; R14 verifies final accuracy. R12 doesn't wait for full implementation.

**Tests:** strict clean build, links/nav, PR no deploy, Pages deployment to expected URL if authorized, scan published files for secrets. **Owns:** docs infrastructure, mkdocs.yml, Pages workflow and general docs; feature-specific docs owned by feature issues after R12. No versioning infrastructure beyond needed source/tag documentation.

### R13 — Implement package, release and install verification

**Goal:** reliable releases distributed as Composer and ZIP, without publishing incomplete v1.

- [ ] Verified Composer package type/vendor/path, dependencies and licence notices; archive build, checksum, SBOM, attestation workflow and test install.
- [ ] Release Drafter labels/categories, protected tags, release procedure; preview artifact marked incomplete and generated from synthetic build if appropriate.
- [ ] Clean archive and Composer installation/migration in fixture environment on both supported RC lines, exclude private and dev files. Verify provenance/checksum.
- [ ] Confirm Packagist name/account and publication procedure; no actual submission or stable publication before authorized gate.

**Tests:** clean checkout package, inspect archive, fresh install and disable, verify dependency/autoload paths, checksum/attestation, no credentials/dev artifacts. **Owns:** packaging scripts, release.yml, releasing/upgrading docs and notices. R14 reruns with completed plugin.

### R14 — Verify complete parity, security and compatibility

**Goal:** release candidate evidence, not new features.

- [ ] Map every advertised public feature in §2 to implemented and passing tests, tool reference/schema count checked (26 proposed tools or documented equivalent capability).
- [ ] End-to-end with current Codex and tested other client if available, actual OAuth flow, all tools, consent, revoke, folder exclusions, activity, read-only/send limit.
- [ ] Full supported RC/PHP/DB matrix, install/upgrade/disable/uninstall/restore verification, normal Roundcube unaffected, package smoke.
- [ ] Negative tests and targeted independent auth/privacy review; secret scan, dependency audit, PHPStan, coverage, conformance suite if supported, Codecov/Sonar/Scorecard evidence or explicitly unresolved blocker.
- [ ] Resolve all critical/high security findings and functional gaps; no false claims of compatibility/privacy. Update actual version support, docs and release known limitations.
- [ ] No expansion of scope as a result of review unless required for documented parity/safety. Fix in linked R14 PR or targeted issue-linked fix PRs only when necessary; every new defect issue gets appropriate label, and link dependency to R14.

**Tests:** full §10.2 matrix and §13 release acceptance evidence. **Owns:** integration/regression tests and evidence, coordinated fixes, final docs corrections. Review bots still optional at this pre-v1 stage.

### R15 — Complete v1.0 readiness and mandatory review integrations

**Goal:** only release after parity and the agreed review policy.

- [ ] R14 accepted, all core issues closed by merged PRs, no critical or high unresolved findings, release build and docs accurate.
- [ ] CodeRabbit installed/authorized/config validated and actual review completed on current release-readiness PR/head; GitHub Copilot authorized and actual review completed on current head. Address findings or document defensible disposition; obtain refreshed reviews after code changes.
- [ ] Configure ongoing v1 review policy (§9.2), verify actual GitHub rules/checks, no false green skipped status. If unavailable, ask owner and block stable release, not earlier previews.
- [ ] Verify release assets, version, checksums/attestation, dependency/SBOM, Pages, security policy and Packagist settings. No assumed external authorization; all outstanding settings recorded.
- [ ] Open R15 PR linked to issue, reviews/current CI gate and auto-merge; after merge, verify final main release candidate. Prepare v1.0.0 draft, ask owner for publication/Packagist authorization if not already explicitly supplied. Publish only authorized tagged assets; validate links/install from released assets. If publication is specifically pending owner action, record as such in PR and issue and do not claim release published.

**Tests:** both review systems actual latest-head evidence, final fresh install, all required checks, no pending blockers, signed provenance/checksum, Pages URL, confirm release opt-in. **Owns:** release policy, final version/changelog/support matrix, readiness evidence. No new product feature.

## 13. Parallel execution schedule and final gates

### 13.1 Dependency graph

```mermaid
flowchart TD
    R00["R00 Bootstrap"] --> R01["R01 CI and quality"]
    R00 --> R02["R02 test fixture"]
    R02 --> R03["R03 integration design"]
    R01 --> R04["R04 MCP + OAuth"]
    R03 --> R04
    R04 --> R05["R05 account + policy"]
    R02 --> R05
    R05 --> R06["R06 settings + control"]
    R05 --> R07["R07 mail read"]
    R05 --> R11["R11 contacts"]
    R07 --> R08["R08 attachments"]
    R07 --> R09["R09 drafts/send"]
    R06 --> R09
    R07 --> R10["R10 organization"]
    R01 --> R12["R12 docs + Pages"]
    R01 --> R13["R13 packaging"]
    R03 --> R13
    R06 --> R14["R14 full verification"]
    R08 --> R14
    R09 --> R14
    R10 --> R14
    R11 --> R14
    R12 --> R14
    R13 --> R14
    R14 --> R15["R15 v1 review + release readiness"]
    R01 --> R15
```

Recommended scheduler, not rigid batches:

| Wave | Ready work | Coordination |
|---|---|---|
| Setup | R00 | Single coordinator, actual issue numbers and main rules |
| A | R01 + R02 | Independent worktrees; agree integration command and matrix |
| B | R03 once R02; R12 once R01 | Architecture gate before transport; docs infrastructure independent |
| C | R04 + R13 once their deps | Packaging skeleton/test install separate from auth; coordinate Composer files |
| D | R05 | Central auth/account/policy contract must merge first |
| E | R06 + R07 + R11 | Settings, mail read and contacts distinct paths; coordinate registry and DB migrations |
| F | R08 + R09 + R10 as deps ready | Mail feature slices in parallel; coordinate shared tool registry and migrations; R09 needs R06 |
| G | R14 | One coordinated regression/security review, independent failure fixes |
| H | R15 | Require both review providers; release decision and package validation |

Run more than one OpenCode agent/worktree only when the dependencies and file ownership permit. Do not parallelize edits to the same shared runtime file without coordinator explicitly sequencing final integration. R04/R05 must establish canonical registry/auth/persistence contracts; feature PRs can register small tool definitions with minimal shared changes. Rebase/retest after preceding merge. Never merge dependent feature branches prematurely simply to increase throughput. If provider provisioning blocked, continue all PRs that don't depend on it (review bots optional pre-v1). R14/R15 cannot waive security or actual compatibility to meet date.

### 13.2 Milestone acceptance

**0.1 Read-only preview:** R00–R07 and R12 accepted (R11/R13 may progress as dependencies allow). Real client can authorize and read synthetic allowed mailbox; default deny writes, account isolation, folder policy, user consent/revocation, logging and documentation. No claim of full parity or production readiness.

**0.2 Full feature preview:** R08–R11, R13 accepted plus 0.1. All reference capability groups demonstrated; safety defaults, test install/upgrade, real native email/contact workflows, preview notes. Still no v1 claim until independent complete verification.

**v1.0 Stable parity:** R14+R15 accepted; all core roadmap issues linked to merged PRs (initial root exception only); full tests and documented compatibility, quality/security settings verified, both CodeRabbit and Copilot reviews mandatory at/from v1, reviewed current head and passing checks, clean package/provenance and release draft. Release publication separately authorized. No outstanding material security failure, cross-account leak, folder bypass, unintended sending or unsupported claimed platform.

### 13.3 Definition of done for every PR

- [ ] Real issue linked with closing keyword, acceptance checklist satisfied; actual change not placeholder closure.
- [ ] No out-of-scope subsystem or speculative complexity; native APIs and existing dependencies preferred.
- [ ] Tests prove success and important denials/failure; appropriate local and GitHub checks green on latest head, all findings addressed or documented.
- [ ] Review evidence current and independent; from v1 both provider reviews completed. No fake approval, skipped check or unsafe bypass.
- [ ] Docs and examples match implementation, no real secrets, private data, unverified compatibility or marketing promises.
- [ ] Squash merge allowed automatically after gate, confirm issue resolves and main green, clean branch/worktree.

### 13.4 Final handover report generated by OpenCode

Provide actual repo/Pages URLs; scaffold commit SHA; issue → PR → merged SHA map; open blockers and status of every issue; tested version matrix; client setup tested versions; scope/feature comparison; CI/coverage/Sonar/Scorecard results and provider review evidence; installation and rollback instructions; release artifact and verification commands; external services requiring owner setup; and known limitations. If release not published, say prepared draft/candidate. Do not claim any runtime or deployment verification that was not performed.

## 14. References and implementation-time checks

Public product descriptions establish feature parity only, not exact internal implementation. Documentation and service APIs may change; check current official records before resolving dependency versions, SDK protocol support, action SHAs and GitHub settings. This plan is not a claim that any specific SDK combination is already tested.

| Reference | Purpose |
|---|---|
| [RoundcubePlus MCP](https://roundcubeplus.com/mcp) and [plugin description](https://roundcubeplus.com/plugins/mcp) | Public functional baseline |
| [Roundcube source](https://github.com/roundcube/roundcubemail), [Plugin API](https://github.com/roundcube/roundcubemail/wiki/Plugin-API), [Plugin hooks](https://github.com/roundcube/roundcubemail/wiki/Plugin-Hooks) | Native integration, supported versions, licence and hooks |
| [Roundcube Composer plugin installer](https://github.com/roundcube/plugin-installer) | Package type and install path |
| [MCP specification](https://modelcontextprotocol.io/specification), [PHP SDK](https://github.com/modelcontextprotocol/php-sdk), [PHP SDK authorization](https://php.sdk.modelcontextprotocol.io/run/authorization/), [conformance test suite](https://github.com/modelcontextprotocol/conformance) | Transport, authorization, tool schemas and actual version compatibility |
| [League OAuth2 Server](https://oauth2.thephpleague.com/) | Maintained OAuth library candidate |
| [Codex MCP documentation](https://developers.openai.com/codex/mcp), [ChatGPT MCP guidance](https://learn.chatgpt.com/docs/extend/mcp) | Current client setup and limitations |
| [OpenCode instructions](https://opencode.ai/docs/instructions/), [permissions](https://opencode.ai/docs/permissions/) | Agent handover and workspace permission setup |
| [GitHub CLI](https://cli.github.com/manual/), [rulesets](https://docs.github.com/en/repositories/configuring-branches-and-merges-in-your-repository/managing-rulesets/available-rules-for-rulesets), [issue dependencies](https://docs.github.com/en/issues/tracking-your-work-with-issues/using-issues/creating-issue-dependencies) | Setup, PR policies and roadmap |
| [GitHub Actions security](https://docs.github.com/en/actions/reference/security/secure-use), [Pages custom workflows](https://docs.github.com/en/pages/getting-started-with-github-pages/using-custom-workflows-with-github-pages) | Least-privilege workflows and documentation deployment |
| [GitHub Sponsors button](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/displaying-a-sponsor-button-in-your-repository), [Release Drafter](https://github.com/release-drafter/release-drafter) | Funding and release notes |
| [Codecov documentation](https://docs.codecov.com/), [SonarQube Cloud GitHub integration](https://docs.sonarsource.com/sonarqube-cloud/discovering-sonarcloud/integration-with-devops-platforms/github), [Scorecard Action](https://github.com/ossf/scorecard-action) | Quality and supply-chain evidence |
| [CodeRabbit configuration](https://docs.coderabbit.ai/configuration/quickstart), [review status](https://docs.coderabbit.ai/pr-reviews/status-check), [schema migration guide](https://docs.coderabbit.ai/configuration/guides/migrate-to-v3) | Optional pre-v1 reviews and mandatory release gate |
| [Copilot review configuration](https://docs.github.com/en/copilot/how-tos/copilot-on-github/set-up-copilot/configure-code-review), [using Copilot review](https://docs.github.com/en/copilot/how-tos/copilot-on-github/use-copilot-agents/copilot-code-review) | Account entitlement, rules and actual review vs approval |
| [MkDocs Material](https://squidfunk.github.io/mkdocs-material/), [Packagist](https://packagist.org/) | Docs and package publication |

**Unresolved owner-dependent details:** verified personal GitHub login, copyright/funding identity, authorization for GitHub Apps and external services, CodeRabbit/Copilot review availability at v1, Packagist namespace/publication and stable release authorization. OpenCode should resolve these at the specified gates, not guess or wait on unrelated implementation tasks.

**Design choices made in this plan:** 16 roadmap slices, 26 proposed tools, sample configuration defaults and matrix, native plugin + existing database, no separate production service, draft-first sending with explicit independent consent/rate cap rather than a new approval workflow, explicit folder selection rather than medical inference, and no optional Sites/advanced classification scope. Treat exact names, dependency versions and test-matrix combinations as implementation decisions subject to verified upstream compatibility; do not expand feature scope beyond parity.

