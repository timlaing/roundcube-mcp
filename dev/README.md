# Development environment

This directory will hold the synthetic integration environment (roadmap R02):
Roundcube 1.6/1.7, a real IMAP server, a local SMTP sink and a supported
database, with fixture accounts A/B.

Current state: scaffold only. `compose.yml` has no services and the Dockerfile
fails closed when run.

Rules:

- Never connect to a real mailbox, SMTP server or Roundcube installation.
- Pin tested versions when R02 lands; no floating images.
- Use a separate Compose project name per worktree for concurrent tests.
