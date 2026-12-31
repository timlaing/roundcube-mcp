# Security Policy

## Reporting a vulnerability

Please report privately via **GitHub Security Advisories**
("Report a vulnerability" on the repository's Security tab). Do not open a
public issue for a suspected vulnerability.

Include: affected component/version, reproduction steps, impact, and any
suggestion for a fix. Sanitized logs only - never send real mail, credentials,
or tokens.

This is a personal open-source project: responses are best effort, with no
guarantee of round-the-clock support. Please allow reasonable time before
public disclosure, coordinated with the maintainer.

## Supported versions

| Version                         | Supported                               |
| ------------------------------- | --------------------------------------- |
| Latest published CalVer release | Yes                                     |
| Earlier releases                | Security fixes at maintainer discretion |

## Security model (summary)

- Plugin disabled on install; writes and sending available by default at the
  admin layer but require explicit per-app consent (mail.write / mail.send
  scopes); administrators may restore read-only or no-send mode.
- Per-app OAuth grants with explicit scopes and folder exclusions (blank allowlist permits all folders).
- Credentials encrypted with a key stored outside the database and web root.
- No storage of message bodies beyond what is needed to serve a request.

See [docs/security.md](docs/security.md) and [docs/privacy.md](docs/privacy.md).
