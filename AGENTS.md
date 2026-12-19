# AGENTS.md - execution rules for AI coding agents

Read this before working in this repository.

## Sources of truth

1. The implementation plan: [docs/development/implementation-plan.md](docs/development/implementation-plan.md)
   (also maintained as a local working copy in `.opencode/plans/`).
2. The GitHub roadmap: issues labelled `roadmap` (`R00`-`R15`), with milestones
   `0.1`, `0.2` and `1.0`. Do not invent roadmap items; `scripts/bootstrap-roadmap.sh`
   seeds them and `scripts/check-roadmap.py` verifies them.

## Rules

- One issue per branch and PR: `roadmap/rNN-short-name` from current `main`.
- Respect issue dependencies; do not stack dependent PRs unless the coordinator sequences them.
- No direct commits to `main` after bootstrap. The single root-commit exception is
  recorded on R00.
- Use a separate worktree for concurrent tasks; never edit the same shared file from
  two concurrent branches.
- Keep scope to the linked issue. Native Roundcube APIs and existing dependencies
  first; no speculative frameworks or services.
- Every placeholder must fail closed and name its roadmap ID. Never leave fake
  working code, invented action SHAs, fake locks, or a check that appears to pass
  without running.
- Tests: run the relevant PHPUnit suites plus `scripts/check.sh` before opening a PR.
  Integration tests use the synthetic environment only (R02).
- Reviews: independent review evidence on the current head. CodeRabbit/Copilot are
  optional before v1 and mandatory from the v1.0 release gate (R15).
- No secrets, real mail, credentials, hostnames, or organization identities in code,
  issues, PRs, examples, CI artifacts, or docs.
- Never use or migrate a real mailbox; never deploy onto a real Roundcube install.
- Ask the owner only for decisions that materially change implementation or need
  account permission, secret, or release authorization.

## Commands (once tooling lands in R01)

```sh
composer install        # dependencies (R01)
composer lint           # PHPCS (R01)
composer analyse        # PHPStan (R01)
composer test           # PHPUnit (R01)
scripts/check.sh        # aggregate local baseline
scripts/test-integration.sh  # synthetic Roundcube environment (R02)
```

## Merge policy

- Squash merge only, after review and required checks; auto-merge is allowed.
- Never bypass checks or protection (`--admin`, `--no-verify`).
- Ask before pushing unless the owner already approved that push.
