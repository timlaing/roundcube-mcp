#!/usr/bin/env bash
# Bootstrap the canonical R00-R15 roadmap on GitHub: labels, milestones and
# one issue per roadmap slice. Idempotent: rerunning never duplicates issues.
# Requires an authenticated gh CLI (no tokens are printed or stored).
set -euo pipefail

OWNER="${OWNER:-$(gh api user --jq .login)}"
REPO="${REPO:-$OWNER/roundcube-mcp}"

echo "Bootstrapping roadmap in $REPO"

# --- Labels -----------------------------------------------------------------
label() {
  local name="$1" color="$2" desc="$3"
  gh label create "$name" --repo "$REPO" --color "$color" --description "$desc" --force >/dev/null
}

label roadmap          "5319e7" "Canonical R00-R15 roadmap work"
label enhancement      "a2eeef" "New capability"
label bug              "d73a4a" "Something is not working"
label documentation    "0075ca" "Docs only"
label maintenance      "fef2c0" "Tooling, CI, repo upkeep"
label security         "b60205" "Security-relevant change"
label dependencies     "0366d6" "Dependency updates"
label area:core        "ededed" "Core architecture"
label area:auth        "ededed" "MCP transport, OAuth, grants"
label area:mail        "ededed" "Mail, attachments, drafts, folders"
label area:contacts    "ededed" "Personal contacts"
label area:ci          "ededed" "CI, tooling, repository setup"
label area:docs        "ededed" "Documentation and Pages"
label area:release     "ededed" "Packaging and release"
label blocked          "d4c5f9" "Waiting on another issue or owner action"
label needs-review     "fbca04" "Ready for independent review"
label breaking         "b60205" "Release Drafter: breaking"
label feature          "a2eeef" "Release Drafter: feature"
label fix              "d73a4a" "Release Drafter: fix"
label internal         "fef2c0" "Release Drafter: internal"
label skip-changelog   "ededed" "Release Drafter: omit from changelog"
label "good first issue" "7057ff" "Approachable starter task"
label "help wanted"    "008672" "Extra attention welcome"

# --- Milestones -------------------------------------------------------------
milestone() {
  local title="$1" desc="$2" titles
  titles=$(gh api "repos/$REPO/milestones?state=all" --jq '.[].title')
  if grep -Fqx "$title" <<< "$titles"; then
    return
  fi
  gh api -X POST "repos/$REPO/milestones" -f title="$title" -f description="$desc" >/dev/null
}

M01="0.1 – Read-only preview"
M02="0.2 – Full feature preview"
M10="1.0 – Stable parity"
milestone "$M01" "Native plugin, MCP/OAuth, restricted read-only mailbox preview"
milestone "$M02" "All reference capability groups implemented and installable"
milestone "$M10" "Parity verified, security reviewed, release ready"

# --- Issues -----------------------------------------------------------------
# issue <ID> <title> <milestone> <labels>; body on stdin.
issue() {
  local rid="$1" title="$2" ms="$3" labels="$4"
  local existing
  existing=$(gh issue list --repo "$REPO" --state all --search "in:title \"[$rid]\"" --json number --jq 'length')
  if [ "$existing" != "0" ]; then
    echo "[$rid] already exists, skipping"
    return
  fi
  gh issue create --repo "$REPO" --title "[$rid] $title" --milestone "$ms" \
    --label "$labels" --body-file - >/dev/null
  echo "[$rid] created"
}

issue R00 "Bootstrap full scaffold and verify repository settings" "$M01" "roadmap,maintenance,area:ci" <<'EOF'
## Goal
Reproducible public repository with the complete initial scaffold, MIT licence and all R00-R15 roadmap issues created.

## Deliverables
- [ ] Verified personal owner, public repository, `main` branch, actual copyright attribution, README pre-release notice, complete tree in the first root commit.
- [ ] All R00-R15 issues created with `roadmap`, area/type labels, milestone and dependency links recorded in the issue bodies; no duplicates.
- [ ] Valid safe configuration examples, workflow skeletons, bootstrap smoke tests, `AGENTS.md`, issue/PR templates, initial docs, review config (CodeRabbit/Copilot), funding placeholder or verified sponsor handle.
- [ ] Baseline CI verified on a real GitHub run; repository settings, security settings and observed `main` rules verified. Absent/blocked external integrations documented, never marked configured.
- [ ] Root-commit direct-main exception recorded; separate R00 PR closes R00 after verification and review; no direct commits to `main` afterwards.

## Depends on
- None.

## Out of scope
- Mail functionality, MCP/OAuth implementation, real Roundcube backend work (R03+).

## Tests
- Clean clone, Composer/format/config validation, initial CI, roadmap issue count and dependency DAG, no secrets or implied implemented features.

## Acceptance checklist
- [ ] Every roadmap issue exists exactly once with the `roadmap` label.
- [ ] First commit is the full scaffold; repository settings verified via API.
- [ ] R00 verification PR merged with `Closes #<R00>`.

## Review notes
Independent review required; CodeRabbit/Copilot optional before v1.

## File ownership
Root scaffold, initial GitHub settings and roadmap issues.
EOF

issue R01 "Establish developer tooling, CI and GitHub quality integrations" "$M01" "roadmap,maintenance,area:ci" <<'EOF'
## Goal
Repeatable checks and actual GitHub automation, not merely YAML files.

## Deliverables
- [ ] Composer dev tools, generated lock as applicable, PHP 8.2-compatible PHPUnit, PHPStan, PHPCS, prek, actionlint/yamllint/Markdown/shell checks; documented commands.
- [ ] Real CI with a stable aggregate check, test job reporting, workflow security permissions, concurrency, action SHA pins, safe fork path, Composer audit, secret scan and dependency review.
- [ ] Dependabot, security alerts/reporting, Codecov, SonarQube Cloud, Scorecard, Release Drafter and verified funding configured; authorization dependencies recorded with safe placeholders when owner action is needed.
- [ ] CodeRabbit/Copilot config present, optional pre-v1; availability and v1 enablement documented.
- [ ] Document which checks are required now versus release gates. No unimplemented test reported as a security success.

## Depends on
- R00.

## Out of scope
- Application features; provider-specific workflows owned by R12/R13.

## Tests
- Local check script; workflow/actionlint; deliberate test failure in a local/draft context confirms the gate fails; fork/PR/main trigger validation; initial external service reports if authorized.

## Acceptance checklist
- [ ] `scripts/check.sh` passes locally and in CI.
- [ ] Aggregate gate is the only required check context.
- [ ] No secret-bearing job runs on fork PRs.

## Review notes
Independent review; verify action SHAs rather than trusting comments.

## File ownership
`.github/workflows` except Pages/release coordination, tooling root files, provider config and review settings.
EOF

issue R02 "Build synthetic Roundcube integration test environment" "$M01" "roadmap,maintenance,area:core" <<'EOF'
## Goal
Inexpensive repeatable tests using actual supported Roundcube and standard protocols.

## Deliverables
- [ ] Compose development setup: isolated Roundcube, IMAP, SMTP sink, supported DB options, fixture accounts A/B, synthetic messages/threads/attachments/contacts.
- [ ] Automated start/seed/test/stop with bounded health wait, no production mail or live SMTP, reproducible version selection, separate project name for concurrent worktrees.
- [ ] Both Roundcube lines and minimum PHP tested; actual image/extension choices recorded; schema/backend combinations described.
- [ ] Fixture privacy sentinels and intended folder policy support negative tests. Reset never touches host/real Roundcube data.

## Depends on
- R00.

## Out of scope
- User-facing plugin features; real mailboxes or credentials.

## Tests
- Boot, login two accounts, native read/send-to-sink, persistence/reset, test-runner smoke.

## Acceptance checklist
- [ ] `scripts/test-integration.sh` brings the stack up, seeds, tests and tears down.
- [ ] No outbound SMTP beyond the sink.
- [ ] Concurrent worktrees do not share containers, DBs or ports.

## Review notes
Independent review; confirm no real data paths mount into containers.

## File ownership
`dev/` integration fixture/setup and runner; coordinates CI matrix with R01.
EOF

issue R03 "Validate plugin architecture, configuration and compatibility" "$M01" "roadmap,maintenance,security,area:core" <<'EOF'
## Goal
Prove the lightweight native Roundcube approach before committing to implementation.

## Deliverables
- [ ] Real plugin entrypoint/discovery hooked correctly on 1.6/1.7, settings and DB bootstrap, safe isolated MCP request route and protected file layout.
- [ ] Maintained MCP and OAuth dependencies chosen after actual PHP 8.2/RC Composer resolution; upstream protocol/auth support and licence compatibility verified; short architecture record with evidence.
- [ ] Config loading/validation with disabled/read-only defaults, explicit trusted origin/HTTPS, bounded settings; example aligned to real Roundcube plugin conventions.
- [ ] Initial DB migration structure and native storage/contacts/SMTP proof in a synthetic context; no reliance on an active browser cookie for MCP. If impossible, block dependent issues and report the architecture limitation.
- [ ] Install directory/type conventions and protected file access confirmed.

## Depends on
- R00, R02.

## Out of scope
- Real OAuth/grants (R04) and credential storage (R05); mail tools.

## Tests
- Config default negative tests, actual plugin load on both versions, no unintended side effects in native webmail, private files denied, dependency resolution and licence review.

## Acceptance checklist
- [ ] `docs/development/architecture.md` records evidence and decisions.
- [ ] Private plugin files are unreachable over HTTP.
- [ ] Dependency choices reproduce from a clean `composer install`.

## Review notes
Independent review of auth boundary assumptions; do not bypass authentication to make a test pass.

## File ownership
Entry file, Composer runtime dependencies, config, architecture doc and migration conventions.
EOF

issue R04 "Implement MCP transport, OAuth and grant persistence" "$M01" "roadmap,security,enhancement,area:auth" <<'EOF'
## Goal
Standard authenticated MCP service using maintained libraries and simple persistence.

## Deliverables
- [ ] Standard routes/discovery, real Streamable HTTP negotiation, tool registry and structured error handling; no real mail tools until R05/R07.
- [ ] Explicit client registration (or the minimum standard mechanism Codex actually requires), native login/consent protocol, S256 PKCE, audience/scopes, token refresh/rotation/revocation.
- [ ] Migrations for client/grant/token storage on all supported DB engines, hashed secrets or library-secured token records, parameterized SQL, per-request grant validation; no cookie-only MCP access.
- [ ] Validated redirect/host/origin and request bounds; no broad CORS or credential URLs.
- [ ] OAuth login/refresh/revocation path tested with synthetic users; disabled/missing configuration handled safely.

## Depends on
- R03, R01.

## Out of scope
- Final settings UI (R06); mail operations; plaintext token shortcuts.

## Tests
- Protocol initialize/list/call with a harmless test-only handler; PKCE negatives, redirect mismatch, wrong audience, expired/revoked tokens, replay, no auth, migrations.

## Acceptance checklist
- [ ] Bearer token only in the Authorization header.
- [ ] One-time authorization codes are atomic.
- [ ] Tokens never appear in logs.

## Review Notes
Independent auth review; verify against the MCP spec version actually negotiated.

## File ownership
`src/Mcp`, `src/Auth/Authorization`, OAuth storage migrations/repository.
EOF

issue R05 "Implement account credentials, scope and folder authorization" "$M01" "roadmap,security,enhancement,area:auth" <<'EOF'
## Goal
Mandatory authorization boundary for every tool.

## Deliverables
- [ ] Explicit backend credential enrolment for the authorized user/account, encryption key outside DB and web root, native Roundcube backend connection; no browser cookie or password scraping.
- [ ] Central grant policy: admin and user enablement, read-only default, scope and account binding, explicit allowed/hidden folders, operation limits, deny unknown contexts. Data model and migrations as needed.
- [ ] Folder IDs and source/destination validated; hidden enumeration and cross-user reads/writes prevented; backend identity binding and sanitized errors.
- [ ] Credential failure/replacement/disable revokes or reauthorizes safely. Native connection tests prove no implicit Seen changes on read.
- [ ] Narrow policy/service API published for R06/R07/R11; fail closed when a feature placeholder is invoked.

## Depends on
- R04, R02.

## Out of scope
- Settings UI (R06); mail tools (R07+); provider-specific auth integrations.

## Tests
- Synthetic A/B isolation, encrypt/decrypt/tamper/missing key, revoked/disabled grant, forbidden scope, hidden nested folder, stale/cross-user ID, TLS verification.

## Acceptance checklist
- [ ] Effective permission is the documented intersection and unknown scopes deny.
- [ ] No cleartext credential in DB, logs or errors.
- [ ] Hidden folder existence is not distinguishable from allowed ones.

## Review Notes
Independent security review is mandatory before dependent features merge.

## File ownership
`src/Auth/GrantPolicy`, `Credentials`, core policy DB changes and the small backend boundary.
EOF

issue R06 "Implement native settings, consent, revocation and activity" "$M01" "roadmap,security,enhancement,area:auth" <<'EOF'
## Goal
End-user control equivalent to the public paid feature description.

## Deliverables
- [ ] Native Roundcube settings page: user enable, explicit credential enrolment, app-specific consent with selected scopes/folders and sending off by default, no password display.
- [ ] Connected app list, last used, revoke one/all or disable access, hidden folder controls, metadata-only activity view and retention/purge.
- [ ] CSRF-protected and escaped native UI, authenticated per-user access, configurable send ceiling and global read-only enforcement surfaced clearly. No custom frontend.
- [ ] Documented behaviour for existing active client tokens and how to reconnect after revocation.

## Depends on
- R05.

## Out of scope
- Custom frontend or skin; mail tool implementation.

## Tests
- Consent/login flow, CSRF, escaped folder/client strings, A cannot view/revoke B, disable and revoke take immediate effect, audit stores no body/subject/recipient/token, retention.

## Acceptance Checklist
- [ ] No secret is ever re-displayed after entry.
- [ ] Revocation invalidates access tokens and downloads promptly.
- [ ] Activity contains metadata only.

## Review Notes
Independent review of CSRF, escaping and per-user checks.

## File ownership
`src/Settings`, `src/Audit`, templates/localization and associated user/activity migrations.
EOF

issue R07 "Implement read-only mailbox tools and Codex integration" "$M01" "roadmap,enhancement,area:mail" <<'EOF'
## Goal
First useful preview: connect Codex to a restricted mailbox.

## Deliverables
- [ ] `list_folders`, `get_folder_status`, `list_messages`, `search_messages`, `get_message`, `get_thread`, `list_identities` with bounded schemas and grant enforcement.
- [ ] Sender/recipient/subject/date/flags/text query via the native backend, cursor pagination, stable IDs with UIDVALIDITY, MIME plaintext normalization, thread lookup within scope.
- [ ] No implicit Seen changes, no excluded-folder data/count/names, no cross-user results; sanitized errors and untrusted-content annotations.
- [ ] Actual remote Codex OAuth connection against a synthetic mailbox; current client/protocol and test commands recorded and docs validated. Other compatible client smoke-tested if available.
- [ ] Production admin enable remains opt-in and default read-only; preview warns about the incomplete feature set.

## Depends on
- R05.

## Out of scope
- Attachments (R08), drafts/sending (R09), mutations (R10), contacts (R11).

## Tests
- Actual IMAP, multi-user/folder canaries, queries/results, flags unchanged, Unicode/MIME, stale UID, cursor, thread hidden results, unauthorized calls, read-only tool visibility.

## Acceptance Checklist
- [ ] Reading never marks messages read.
- [ ] Hidden folders leak nothing through errors, counts or cursors.
- [ ] Codex connects with real OAuth against fixtures.

## Review Notes
Independent review; verify tool schemas against implementation.

## File ownership
`MailService`, read subset of `FolderService`, read tool definitions and client/tool docs for this scope.
EOF

issue R08 "Implement attachment access" "$M02" "roadmap,enhancement,area:mail" <<'EOF'
## Goal
Real attachment metadata, safe bounded text extraction and authenticated download.

## Deliverables
- [ ] `list_attachments`, `extract_attachment_text`, `download_attachment` with grants and attachment enablement, content type/size limits, correct part ownership and protected download.
- [ ] No external content fetching, active HTML/script, arbitrary path, archive expansion, public bearer link or hidden/cross-account part access.
- [ ] Tool docs expose supported text types and client download limitations.

## Depends on
- R07.

## Out of scope
- OCR, document converters, scanning services, PDF/archive execution.

## Tests
- Ordinary text attachment, binary download, MIME spoof/oversize/hostile filename, invalid part, excluded folder, revoked grant, cross-user access.

## Acceptance Checklist
- [ ] Downloads recheck authorization at retrieval.
- [ ] Only allowlisted text types are extracted, bounded.

## Review Notes
Independent review of MIME handling and download protection.

## File ownership
`AttachmentService`, attachment registry/docs/tests.
EOF

issue R09 "Implement drafts, replies, forwarding and controlled send" "$M02" "roadmap,security,enhancement,area:mail" <<'EOF'
## Goal
Normal editable Roundcube drafts with separately authorized safe sending.

## Deliverables
- [ ] `create_draft`, `reply_draft`, `forward_draft`, `update_draft`, `send_draft`; drafts live in the IMAP Drafts mailbox and native Roundcube can open/edit them. Standard reply/thread headers, no raw SMTP arguments.
- [ ] Configured identity and recipients validated, send permission/admin switch, per-user hourly atomic rate limit across clients, safe retry/ambiguity handling; no hidden source message/body.
- [ ] Native SMTP sink verified, Sent handling per Roundcube/backend config, explicit partial-failure message if the Sent copy fails. No implicit sending while creating drafts.
- [ ] Explain that clients should ask for confirmation; explicit send consent is the core boundary; leave sending disabled for manual-only workflows. No new mandatory per-send approval framework.

## Depends on
- R07, R06.

## Out of scope
- Automatic replies; SMTP relay; exactly-once delivery claims.

## Tests
- Draft visibility/update/reply/forward, default send deny, missing scope, invalid From/recipient/header injection, hourly cap concurrency and repeated send, simulated SMTP/Sent failures, no unexpected delivery.

## Acceptance Checklist
- [ ] Sending is impossible without `mail.send` and the separate admin toggle.
- [ ] Ambiguous SMTP outcomes are never silently retried.
- [ ] Drafts are ordinary IMAP drafts.

## Review Notes
Independent review of send path and rate-limit atomicity.

## File ownership
`DraftService`, draft/send rate bookkeeping, registry/docs/tests.
EOF

issue R10 "Implement message and folder management" "$M02" "roadmap,enhancement,area:mail" <<'EOF'
## Goal
Organize mail while respecting boundaries and native special folders.

## Deliverables
- [ ] `set_message_flags`, `move_messages`, `trash_messages`, `create_folder`, `rename_folder`, `move_folder`; archive via move to a configured allowed folder.
- [ ] Source/destinations validated, grant separation, per-item error/partial outcomes, standard flags only, bounded batches, native folder delimiters, safe hidden-policy updates/invalidation on folder moves.
- [ ] Never permanent delete, expunge unrelated mail or automatically broaden access. Unavailable capabilities are explicitly rejected.

## Depends on
- R07.

## Out of scope
- Permanent deletion/expunge, mass flagging, unrestricted wildcards.

## Tests
- Mark read/unread, flags, move/Trash/archive, invalid destination, nested folder rename/move, hidden source/dest, cross-user refs, partial backend failures, no expunge.

## Acceptance Checklist
- [ ] No expunge path exists.
- [ ] A rename/move never silently grants access to excluded content.
- [ ] Partial failures are reported per item.

## Review Notes
Independent review of folder policy interactions.

## File ownership
`FolderService` write operations and `MailService` write methods, registry docs and tests.
EOF

issue R11 "Implement personal contacts tools" "$M02" "roadmap,enhancement,area:contacts" <<'EOF'
## Goal
Contact parity using the native per-user address book.

## Deliverables
- [ ] `list_contacts`, `search_contacts`, `get_contact`, `save_contact` (add/edit) and `delete_contact` (single entry), scope and account isolation.
- [ ] Native supported personal address book only; no global/directory/shared contacts by default; name/email/phone validation, bounded pagination and errors.
- [ ] Document irreversible contact deletion and client confirmation recommendation; no bulk delete or contact synchronization.

## Depends on
- R05.

## Out of scope
- Global/shared directory access, bulk operations, sync.

## Tests
- CRUD in Roundcube and MCP, Unicode, search/pagination, denied writes, another user's ID, malformed fields, global store denied.

## Acceptance Checklist
- [ ] Per-user isolation proven with fixture accounts.
- [ ] Only the personal address book is reachable.

## Review Notes
Independent review; verify no shared address book path.

## File ownership
`ContactService`, contact tools/docs/tests.
EOF

issue R12 "Implement documentation and GitHub Pages" "$M01" "roadmap,documentation,area:docs" <<'EOF'
## Goal
Useful public developer and user documentation from the early preview.

## Deliverables
- [ ] MkDocs Material, real dependency lock, full navigation and strict build; docs workflow authorized main deploy, PR build only, Pages source and actual site URL verified.
- [ ] Installation/configuration/security/privacy/client/tool/upgrade docs accurately distinguish planned vs implemented. Initial setup/architecture sections link the roadmap and clearly mark preview.
- [ ] Contribution and security reporting guide, release process, verified badge URLs and optional verified Sponsors funding; no fake links or credentials.
- [ ] Each implementation PR updates its own docs; R14 verifies final accuracy. R12 does not wait for full implementation.

## Depends on
- R00, R01.

## Out of scope
- A versioning service beyond source/tag documentation; custom frontend.

## Tests
- Strict clean build, links/nav, PR no-deploy, Pages deployment to the expected URL if authorized, scan published files for secrets.

## Acceptance Checklist
- [ ] `uv run mkdocs build --strict` passes.
- [ ] No secret or fixture content is published.

## Review Notes
Independent review of accuracy claims (planned vs implemented).

## File ownership
Docs infrastructure, `mkdocs.yml`, Pages workflow and general docs; feature docs owned by feature issues after R12.
EOF

issue R13 "Implement package, release and install verification" "$M02" "roadmap,maintenance,area:release" <<'EOF'
## Goal
Reliable releases distributed as Composer and ZIP without publishing an incomplete v1.

## Deliverables
- [ ] Verified Composer package type/vendor/path, dependencies and licence notices; archive build, checksum, SBOM, attestation workflow and test install.
- [ ] Release Drafter labels/categories, protected tags, release procedure; preview artifact marked incomplete and generated from a synthetic build if appropriate.
- [ ] Clean archive and Composer installation/migration in the fixture environment on both supported Roundcube lines, excluding private and dev files. Provenance/checksum verified.
- [ ] Packagist name/account and publication procedure confirmed; no actual submission or stable publication before the authorized gate.

## Depends on
- R03, R01.

## Out of Scope
- Publishing v1.0 or submitting to Packagist without owner authorization.

## Tests
- Clean checkout package, inspect archive, fresh install and disable, verify dependency/autoload paths, checksum/attestation, no credentials/dev artifacts.

## Acceptance Checklist
- [ ] ZIP installs into a fresh Roundcube and activates.
- [ ] No test, dev or secret file ships in the archive.

## Review Notes
Independent review of release workflow permissions and archive contents.

## File ownership
Packaging scripts, `release.yml`, releasing/upgrading docs and notices.
EOF

issue R14 "Verify complete parity, security and compatibility" "$M10" "roadmap,maintenance,security,area:core" <<'EOF'
## Goal
Release-candidate evidence, not new features.

## Deliverables
- [ ] Map every advertised public feature (§2) to implemented and passing tests; tool reference/schema count checked (26 proposed tools or documented equivalent capability).
- [ ] End-to-end with current Codex and a tested other client if available: actual OAuth flow, all tools, consent, revoke, folder exclusions, activity, read-only/send limit.
- [ ] Full supported RC/PHP/DB matrix, install/upgrade/disable/uninstall/restore verification, normal Roundcube unaffected, package smoke.
- [ ] Negative tests and targeted independent auth/privacy review; secret scan, dependency audit, PHPStan, coverage, conformance suite if supported, Codecov/Sonar/Scorecard evidence or explicitly unresolved blocker.
- [ ] Resolve all critical/high security findings and functional gaps; no false compatibility/privacy claims. Update version support, docs and known limitations.
- [ ] No scope expansion from review unless required for documented parity/safety. New defects get labelled issues linked to R14.

## Depends on
- R06, R08, R09, R10, R11, R12, R13.

## Out of Scope
- New product features; v1.0 mandatory bot review (R15).

## Tests
- Full §10.2 matrix and §13 release acceptance evidence.

## Acceptance Checklist
- [ ] No critical/high finding remains open.
- [ ] Every claimed capability has a test reference.
- [ ] Known limitations honestly documented.

## Review Notes
Independent review plus targeted auth/privacy review; bots still optional at this stage.

## File ownership
Integration/regression tests and evidence, coordinated fixes, final docs corrections.
EOF

issue R15 "Complete v1.0 readiness and mandatory review integrations" "$M10" "roadmap,maintenance,area:release" <<'EOF'
## Goal
Release only after parity and the agreed review policy.

## Deliverables
- [ ] R14 accepted, all core issues closed by merged PRs, no critical/high unresolved findings, release build and docs accurate.
- [ ] CodeRabbit installed/authorized/config validated with an actual completed review on the current release-readiness head; GitHub Copilot authorized with an actual completed review on the current head. Findings addressed or defensibly dispositioned; refreshed reviews after code changes.
- [ ] Ongoing v1 review policy (§9.2) configured, actual GitHub rules/checks verified, no false green skipped status. If unavailable, ask the owner and block the stable release, not earlier previews.
- [ ] Release assets, version, checksums/attestation, dependency SBOM, Pages, security policy and Packagist settings verified; outstanding settings recorded.
- [ ] R15 PR linked to the issue, reviewed, current CI gate green, auto-merge; after merge verify the final main release candidate. Prepare the v1.0.0 draft and ask the owner for publication/Packagist authorization. Publish only authorized tagged assets and validate links/install from released assets.

## Depends on
- R14, R01.

## Out of Scope
- New product features; unattended release publication.

## Tests
- Both review systems with actual latest-head evidence, final fresh install, all required checks, no pending blockers, signed provenance/checksum, Pages URL, confirmed release opt-in.

## Acceptance Checklist
- [ ] Both bot reviews completed on the current head.
- [ ] Owner authorization recorded for publication.
- [ ] Release draft verified from the released assets.

## Review Notes
Independent review plus both mandatory bot reviews on the current head.

## File ownership
Release policy, final version/changelog/support matrix, readiness evidence.
EOF

echo "Roadmap bootstrap complete."
