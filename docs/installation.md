# Installation

!!! warning "Not installable yet"
There is no release and the plugin does not activate any functionality.
This page will be completed by roadmap R03 (architecture) and R13
(packaging).

Planned requirements (targets, not yet verified):

- Roundcube 1.6 or 1.7
- PHP 8.2 or higher where supported
- MySQL/MariaDB, PostgreSQL or SQLite (Roundcube's existing database)

Planned install paths, once available:

1. Composer package `timlaing/roundcube-mcp` (reserved name, not yet
   published) into the Roundcube plugins directory, or the release ZIP
   (verified with its `SHA256SUMS`).
2. Add `roundcube_mcp` to the Roundcube `plugins` configuration.
3. Run the plugin SQL migration and create the protected key material.
4. Configure `config.inc.php` from `config.inc.php.dist` (disabled by default).

Never install against a production mailbox for testing; use the synthetic
environment (roadmap R02).
