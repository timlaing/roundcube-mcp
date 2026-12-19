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

| Version           | Supported |
| ----------------- | --------- |
| None released yet | -         |

A support table is added at the first preview release and updated per
release. The pre-release scaffold has no security guarantees beyond its
published source.

## Security model (summary)

- Plugin disabled on install; read-only when enabled; writes and sending
  separately enabled.
- Per-app OAuth grants with explicit scopes and folder selection.
- Credentials encrypted with a key stored outside the database and web root.
- No storage of message bodies beyond what is needed to serve a request.

See [docs/security.md](docs/security.md) and [docs/privacy.md](docs/privacy.md)
(being written; scaffold placeholders).

## Never test with real credentials

Use the synthetic fixture environment only (roadmap R02).
