# Upgrading

## Procedure

1. Back up the Roundcube config, database and protected key material.
2. Install the compatible new code.
3. Run plugin migrations.
4. Validate grants, read-only defaults and normal mail.
5. Roll back code and database together if necessary.

Releases use CalVer `YYYY.MM.N` (year, month, patch counter within the month).
Upgrade notes per release appear in `CHANGELOG.md` and the release notes.

Distribution: Composer package `timlaing/roundcube-mcp` or the release ZIP
with its `SHA256SUMS`, provenance attestation and CycloneDX SBOM. Verify
checksums before installing.
