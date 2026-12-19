# Releasing

There are no releases yet. Roadmap R13 implements packaging and R15 gates the
first stable release.

## Versioning

CalVer `YYYY.MM.N`: year, month, patch counter within the month (for example
`2026.12.0`). Tags drive Composer package versions; avoid duplicate manual
version fields.

## Planned process

1. Release Drafter prepares a draft from merged PR labels.
2. `scripts/package.sh` builds the ZIP (runtime only, no dev files), checksum,
   SBOM and provenance attestation.
3. `scripts/release-verify.sh` validates the artifact and a fresh install.
4. Owner authorizes publication; `release.yml` publishes tagged assets.
5. Packagist update follows only with confirmed namespace and authorization.

Never publish automatically on main pushes, never commit signing keys, and
keep prior release assets immutable.
