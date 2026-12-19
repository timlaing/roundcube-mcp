# Contributing

See the repository [CONTRIBUTING.md](https://github.com/timlaing/roundcube-mcp/blob/main/CONTRIBUTING.md)
and [AGENTS.md](https://github.com/timlaing/roundcube-mcp/blob/main/AGENTS.md)
for the binding rules.

Summary:

- One issue per branch/PR (`roadmap/rNN-short-name`), squash merge only.
- Respect roadmap dependencies; parallel work needs separate worktrees and
  explicit sequencing for shared files.
- Keep scope to the issue, prefer native APIs and existing dependencies.
- Tests and docs belong to the same PR as the code.
- Never use real mail, credentials or a production Roundcube.
- Every PR needs independent review on the current head; CodeRabbit/Copilot
  are optional before v1.0 and mandatory from the v1.0 release gate.
