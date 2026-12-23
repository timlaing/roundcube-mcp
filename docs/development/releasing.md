# Releasing

Releases use CalVer `YYYY.MM.N`: year, month, patch counter within the month
(for example `2026.12.0`). Tags drive the Composer package version; there are
no manual version fields in the code.

## Status

No release exists yet. The tooling below is implemented (roadmap R13) and runs
in CI; publication is a separate owner-authorized action (R15).

## Build and verify locally

```sh
composer install
scripts/package.sh 2026.12.0        # dist/ ZIP + SHA256SUMS + CycloneDX SBOM
scripts/release-verify.sh           # checksum, contents, syntax, autoload
RC_HTTP_PORT=18080 scripts/release-verify.sh --install  # real install in the dev Roundcube
```

`COMPOSER_BIN` can point at an alternate Composer executable. The archive
contains only runtime files and installed production dependencies: no tests,
dev tooling, docs sources, CI files or local configuration.

## GitHub release procedure

1. Merge all intended PRs; the release is built from verified `main`.
2. Dispatch the `Release` workflow with the CalVer version and
   `publish: false`. It builds, verifies, attests provenance
   (`actions/attest-build-provenance`) and creates/updates a **draft** release
   with the ZIP, `SHA256SUMS` and SBOM.
3. Review the draft notes and assets.
4. The owner authorizes publication: dispatch again with `publish: true` (or
   edit the draft in the GitHub UI). Nothing is published automatically on
   main pushes.

## Packagist

- Package name: `timlaing/roundcube-mcp` (checked available 2026-12-23).
- Submission requires the owner's Packagist account and the GitHub OAuth
  hook; do not submit before the owner authorizes it (R15). Never commit the
  webhook token.

## Upgrade notes

Each release lists changes, known limitations, upgrade and rollback steps.
Back up the Roundcube config, database and protected key material before
upgrading; see [Upgrading](../upgrading.md).
