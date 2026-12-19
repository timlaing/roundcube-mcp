# R00 bootstrap record

Verification record for [R00 - Bootstrap full scaffold and verify repository settings](https://github.com/timlaing/roundcube-mcp/issues/1).

| Item                 | Value                                                    |
| -------------------- | -------------------------------------------------------- |
| Repository           | https://github.com/timlaing/roundcube-mcp (public)       |
| Owner                | `timlaing` (verified via `gh api user --jq .login`)      |
| Git author           | Tim Laing `<11019084+timlaing@users.noreply.github.com>` |
| Scaffold root commit | `eaccd8f` (direct-main exception, recorded on R00)       |
| Default branch       | `main`                                                   |

## Issue map

| ID  | Issue                                                      | Milestone |
| --- | ---------------------------------------------------------- | --------- |
| R00 | [#1](https://github.com/timlaing/roundcube-mcp/issues/1)   | 0.1       |
| R01 | [#2](https://github.com/timlaing/roundcube-mcp/issues/2)   | 0.1       |
| R02 | [#3](https://github.com/timlaing/roundcube-mcp/issues/3)   | 0.1       |
| R03 | [#4](https://github.com/timlaing/roundcube-mcp/issues/4)   | 0.1       |
| R04 | [#5](https://github.com/timlaing/roundcube-mcp/issues/5)   | 0.1       |
| R05 | [#6](https://github.com/timlaing/roundcube-mcp/issues/6)   | 0.1       |
| R06 | [#7](https://github.com/timlaing/roundcube-mcp/issues/7)   | 0.1       |
| R07 | [#8](https://github.com/timlaing/roundcube-mcp/issues/8)   | 0.1       |
| R08 | [#9](https://github.com/timlaing/roundcube-mcp/issues/9)   | 0.2       |
| R09 | [#10](https://github.com/timlaing/roundcube-mcp/issues/10) | 0.2       |
| R10 | [#11](https://github.com/timlaing/roundcube-mcp/issues/11) | 0.2       |
| R11 | [#12](https://github.com/timlaing/roundcube-mcp/issues/12) | 0.2       |
| R12 | [#13](https://github.com/timlaing/roundcube-mcp/issues/13) | 0.1       |
| R13 | [#14](https://github.com/timlaing/roundcube-mcp/issues/14) | 0.2       |
| R14 | [#15](https://github.com/timlaing/roundcube-mcp/issues/15) | 1.0       |
| R15 | [#16](https://github.com/timlaing/roundcube-mcp/issues/16) | 1.0       |

All issues carry the `roadmap` label. `scripts/check-roadmap.py` verifies one issue
per ID, the label, and a cycle-free dependency graph; `scripts/bootstrap-roadmap.sh`
is idempotent (rerun creates nothing).

## CI

- First run on `main`: [50502052228](https://github.com/timlaing/roundcube-mcp/actions/runs/50502052228) - success.
- Observed check names: `php-syntax`, `CI / gate` (aggregate).
- Required status check on `main`: `CI / gate` only.

## Repository settings verified

| Setting                                 | State                                                                                                                               |
| --------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Visibility / default branch             | Public / `main`                                                                                                                     |
| Issues                                  | Enabled                                                                                                                             |
| Merge methods                           | Squash only; auto-merge enabled; merged branches deleted automatically                                                              |
| Topics                                  | roundcube, roundcube-plugin, mcp, model-context-protocol, imap, smtp, php, self-hosted                                              |
| Secret scanning + push protection       | Enabled                                                                                                                             |
| Dependabot alerts + security updates    | Enabled                                                                                                                             |
| Private vulnerability reporting         | Enabled                                                                                                                             |
| Actions workflow permissions            | Default read-only; Actions cannot create/approve PRs                                                                                |
| Ruleset `main protection` (id 29987896) | Active: PR required, `CI / gate` required, strict up-to-date, review-thread resolution, no force push, no deletion, 0 bypass actors |

## Clean-clone verification

From a fresh clone of `eaccd8f` with `composer install`:

- PHPUnit: 81 tests, 149 assertions - pass (runner warning: no coverage driver installed locally).
- PHPStan: no errors.
- PHPCS: clean.
- `scripts/check.sh`: pass (explicit SKIPs only for unavailable tooling).
- Strict MkDocs build and Docker Compose config validated before the root commit.

## Deviations from the plan tree (§7)

- `.github/roadmap.yml` intentionally **not** created (owner decision, 2026-12-19):
  the roadmap is tracked as GitHub issues with the `roadmap` label, not a manifest.
- `stubs/rcube_plugin.stub.php` added for PHPStan; R03 replaces it with
  version-compatible Roundcube stubs.
- `composer.lock` and `uv.lock` are committed from real resolution, not fake.
- `.opencode/` stays local (gitignored) and holds the working plan copy; the tracked
  copy is `docs/development/implementation-plan.md`.

## Not configured yet

Codecov, SonarQube Cloud, Scorecard, Release Drafter, dependency review, secret-scan
CI job, Pages deployment and CodeRabbit/Copilot actual reviews remain disabled
skeletons owned by R01/R12/R13/R15 or owner authorization. The GitHub
Sponsors handle is configured in `.github/FUNDING.yml`. Nothing above is
marked configured before it works.
