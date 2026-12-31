# Testing

## Local commands

```sh
composer install
composer lint          # PHPCS (PSR-12)
composer analyse       # PHPStan, level 8
composer test          # PHPUnit, no coverage
composer test:coverage # PHPUnit with coverage (needs pcov/xdebug)
composer check         # lint + analyse + test
uv run --locked --no-build mkdocs build --strict  # documentation
scripts/check.sh       # PHP syntax, manifest, PHPStan, PHPCS, PHPUnit
```

## CI checks

`CI / gate` is the single required check on `main`; it aggregates:

| Job             | What it proves                                                                                                       |
| --------------- | -------------------------------------------------------------------------------------------------------------------- |
| `php-syntax`    | `php -l` on every authored file, JSON manifest validity                                                              |
| `composer`      | `composer validate --strict`, install, `composer audit`                                                              |
| `quality`       | PHPCS and PHPStan level 8 on the minimum PHP 8.2                                                                     |
| `phpunit`       | Unit tests with pcov coverage output                                                                                 |
| `config-checks` | yamllint, markdownlint-cli2, actionlint, shellcheck                                                                  |
| `integration`   | `scripts/test-integration.sh` and `scripts/test-mcp.sh`: synthetic stacks, smoke checks, authenticated HTTP MCP flow |
| `protocol`      | `scripts/test-protocol.sh`: MCPJam protocol conformance plus mcp-testbench schema lint and breaking-change checks    |

Separate workflows: `Security` (gitleaks secret scan), `Dependency review`
on PRs, `Code quality` (Codecov upload and SonarQube Cloud scan), `Docs`,
`Scorecard`, `Release Drafter` and `Release`. SonarCloud quality gate and
Codecov project/patch checks are green on `main`.

## Test layers

| Layer       | Tool                                           | Scope                                             |
| ----------- | ---------------------------------------------- | ------------------------------------------------- |
| Unit        | PHPUnit                                        | policy, schemas, errors, services                 |
| Integration | Docker Compose + real Roundcube/IMAP/SMTP sink | auth, mail, contacts, settings, migrations        |
| Protocol    | MCP conformance suite where maintained         | initialize, tools/list, tools/call, errors        |
| Coverage    | Clover -> Codecov/Sonar                        | >= 80% line overall, strong auth/privacy branches |

Fixtures are synthetic only (accounts A/B, sentinel text, no real personal
data). Never run against a real mailbox or send outbound mail.

## Standard OAuth discovery end-to-end (synthetic replica)

The Ubuntu/Roundcube Apache replica in `dev/vps/` exercises standard RFC 9728 /
RFC 8414 discovery through the existing Roundcube vhost, including the 401
`WWW-Authenticate` challenge and a full PKCE OAuth + MCP flow:

```sh
docker compose -f dev/vps/compose.yml up -d --build
GREENMAIL_IMAP_PORT=3143 GREENMAIL_SMTP_PORT=3025 python3 dev/seed-fixtures.py
python3 dev/vps/flow-test.py
docker compose -f dev/vps/compose.yml down -v
```

Host ports can be overridden with the `VPS_*_PORT` variables (pass matching
`VPS_BASE` and GreenMail ports to the fixture/flow scripts). This stack also
uses synthetic-only fixtures and never touches real mail.

## Authenticated HTTPS replica

The VPS replica now serves genuine HTTPS on `VPS_HTTPS_PORT` (default 8443)
using a synthetic CA generated inside the container. `dev/vps/flow-test.py`
retrieves that CA and verifies the server certificate; discovery URLs are not
rewritten and production TLS is not relaxed. HTTP remains available on
`VPS_HTTP_PORT` for the existing disabled-endpoint checks.

## P2 conformance assessment (issue #67)

- MCPJam OAuth conformance: assessed for interactive release validation only.
  Preregistered and opt-in CIMD clients are supported; Roundcube's explicit
  consent screen is preserved. CLI headless mode assumes automatic consent and
  client-credentials/DCR, which this plugin does not support, so it is not
  used in mandatory CI.
- Official MCP Conformance Suite 0.2.0: applicable scenarios are
  `server-initialize`, `tools-list`, and HTTP header validation. Scenarios
  requiring a bearer-token flag or synthetic SDK-specific tools are excluded
  because the suite has no authenticated-mode support and would require
  bypassing auth or rewriting Host headers. A loopback-only forwarding adapter
  is not used. Coverage is therefore a documented subset, not full conformance.
- pytest-mcptest is deferred: it overlaps the existing Python flow and
  requires SDK 2.x authentication configuration that the locked SDK 0.10.0
  does not provide.

## Authenticated HTTP MCP (enabled endpoint)

`scripts/test-mcp.sh` boots the same synthetic `dev/vps/compose.yml` stack but
enables the plugin's authenticated HTTP endpoint and runs `dev/vps/flow-test.py`
against it. It obtains short-lived synthetic OAuth credentials via real Roundcube
login and explicit consent, then verifies discovery, 401 handling, token
validation, PKCE/CSRF/redirect checks, account and folder isolation, hidden
folders, no read-side `\Seen` changes, and denied mutations/sends without side
effects:

```sh
scripts/test-mcp.sh
```

This is the mandatory authenticated integration path in the `integration` CI job
alongside `scripts/test-integration.sh`. Keep credentials out of stdout and
artifacts; the runner uses unconditional volume teardown on exit.

## Protocol conformance

`scripts/test-protocol.sh` boots the same synthetic authenticated stack, obtains
an ephemeral synthetic bearer token, and runs:

- `@mcpjam/cli@7.5.0` protocol suite (`--suite protocol`,
  `--protocol-version 2025-11-25`, `--fixture-tool roundcube_mcp_ping`,
  `--reporter junit-xml`), with telemetry and cloud upload disabled.
- `mcp-testbench` 0.4.0 schema lint and breaking-change checks against
  `tests/Protocol/baseline.json`.

Reports are written to `tests/Protocol/reports/` (JUnit XML plus stderr).
Baseline files (`mcp-snapshot.json`, `baseline.json`) change only through an
explicit, reviewed update. mcp-testbench warnings are non-blocking initially;
lint errors and incompatible schema changes fail the check.
