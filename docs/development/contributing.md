# Contributing

See the repository [CONTRIBUTING.md](https://github.com/timlaing/roundcube-mcp/blob/main/CONTRIBUTING.md)
and [AGENTS.md](https://github.com/timlaing/roundcube-mcp/blob/main/AGENTS.md)
for the binding rules.

Summary:

- One issue per branch/PR, squash merge only.
- Use separate worktrees and explicit sequencing for shared files.
- Keep scope to the issue, prefer native APIs and existing dependencies.
- Tests and docs belong to the same PR as the code.
- Never use real mail, credentials or a production Roundcube.
- Every PR needs independent review on the current head and a passing CI gate.
