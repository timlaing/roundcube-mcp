# AGENTS.md - execution rules for AI coding agents

Read this before working in this repository.

## Sources of truth

- The implementation plan: [docs/development/implementation-plan.md](docs/development/implementation-plan.md)
  (also maintained as a local working copy in `.opencode/plans/`).
- Current `main` and the passing CI gate.

## Rules

- One issue per branch and PR from current `main`; keep scope to the linked issue.
- No direct commits to `main`. Use a separate worktree for concurrent tasks;
  never edit the same shared file from two concurrent branches.
- Native Roundcube APIs and existing dependencies first; no speculative frameworks or services.
- Every placeholder must fail closed. Never leave fake working code, invented
  action SHAs, fake locks, or a check that appears to pass without running.
- Tests: run the relevant PHPUnit suites plus `scripts/check.sh` before opening a PR.
  Integration tests use the synthetic environment only.
- Reviews: independent review evidence on the current head.
- No secrets, real mail, credentials, hostnames, or organization identities in code,
  issues, PRs, examples, CI artifacts, or docs.
- Never use or migrate a real mailbox; never deploy onto a real Roundcube install.
- Ask the owner only for decisions that materially change implementation or need
  account permission, secret, or release authorization.

## Commands

```sh
composer install        # dependencies
composer lint           # PHPCS
composer analyse        # PHPStan
composer test           # PHPUnit
scripts/check.sh        # aggregate local baseline
scripts/test-integration.sh  # synthetic Roundcube environment
```

## Merge policy

- Squash merge only, after review and required checks; auto-merge is allowed.
- Never bypass checks or protection (`--admin`, `--no-verify`).
- Ask before pushing unless the owner already approved that push.
