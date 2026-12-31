# Installation

## Requirements

- Roundcube 1.6 LTS (verified on 1.6.11 and 1.6.22)
- PHP 8.2 or higher (verified on 8.5.4) with `pdo`, `pdo_mysql`/`pdo_sqlite`/
  `pdo_pgsql`, `mbstring`, `sodium`, `openssl`, `intl`, `curl`, `zip`, `gd`
- MySQL/MariaDB, PostgreSQL or SQLite (Roundcube's existing database)
- HTTPS origin for the MCP OAuth endpoints

!!! note "PHP 8.5 and Roundcube 1.6.11"
Ubuntu 26.04 ships PHP 8.5, which defines `array_first()` natively.
Roundcube 1.6.11 declares an unguarded polyfill of the same function and
fails with `Cannot redeclare function array_first()`. Guard the polyfill in
`program/lib/Roundcube/bootstrap.php` with
`if (!function_exists('array_first'))`, or upgrade Roundcube to a release
that includes the fix.

## Steps

1. Back up your Roundcube configuration, database and existing plugins.
2. Install the plugin:

   - **Composer:** `composer require timlaing/roundcube-mcp` from your Roundcube
     root; `roundcube/plugin-installer` places it in `plugins/roundcube_mcp`.
   - **Release ZIP:** download `roundcube-mcp-vX.Y.Z.zip`, `SHA256SUMS` and the
     CycloneDX SBOM from [GitHub Releases](https://github.com/timlaing/roundcube-mcp/releases),
     verify with `sha256sum -c SHA256SUMS`, and extract `roundcube_mcp/` into
     your Roundcube `plugins/` directory. The ZIP contains production
     dependencies and the `.htaccess` file that denies direct access to private
     plugin files.

3. Generate protected key material outside the web root, readable only by the
   web server user:

   ```sh
   php plugins/roundcube_mcp/scripts/generate-keys.php \
       /etc/roundcube-mcp/keys /etc/roundcube-mcp/credential.key
   chown -R root:www-data /etc/roundcube-mcp
   chmod 0750 /etc/roundcube-mcp /etc/roundcube-mcp/keys
   chmod 0640 /etc/roundcube-mcp/credential.key /etc/roundcube-mcp/keys/*
   ```

4. Copy `config.inc.php.dist` to `plugins/roundcube_mcp/config.inc.php` and set
   at minimum `roundcube_mcp_enabled = true` and `roundcube_mcp_public_base_url`
   to the full HTTPS URL of the plugin directory (for example
   `https://webmail.example.com/plugins/roundcube_mcp`), plus
   `roundcube_mcp_oauth_key_dir` and `roundcube_mcp_credential_key_file`.
5. Add `roundcube_mcp` to `$config['plugins']` in Roundcube's config.
6. On Apache with `mod_php`, enable `CGIPassAuth On` for the Roundcube directory
   so the `Authorization: Bearer ...` header reaches PHP. Include the bundled
   discovery rewrite rules in the existing Roundcube virtual host (with
   `mod_rewrite` enabled, no extra daemon or service):

   ```apache
   Include /path/to/roundcube/plugins/roundcube_mcp/apache/well-known.conf
   ```

   This routes `/.well-known/oauth-protected-resource*` and
   `/.well-known/oauth-authorization-server*` to `mcp.php`, which validates each
   path against `roundcube_mcp_public_base_url` and returns 404 for unknown
   paths. The bundled `.htaccess` denies direct access to all plugin files
   except `mcp.php` and static skin assets; for Nginx, add equivalent deny and
   well-known rewrite rules.

7. Register each OAuth public PKCE client (for example Codex):

   ```sh
   ROUNDCUBE_ROOT=/var/www/roundcube php \
       plugins/roundcube_mcp/scripts/register-oauth-client.php \
       --client-id=codex --redirect-uri=http://127.0.0.1:8765/callback --name=Codex
   ```

   Redirect URIs must be HTTPS or an OAuth loopback URL.

8. Connect the MCP client to `<public_base_url>/mcp.php?route=mcp` and complete
   the OAuth browser login and consent flow. Approving consent derives the
   backend credentials from the authenticated Roundcube session for that
   `(user_id, client_id)` pair; no secondary enrollment is needed.
9. In Roundcube Settings ▸ AI (MCP) access, review and revoke connected apps.
   Revoking an app deletes its stored backend credential.

See [Configuration](configuration.md) for all settings, key permissions and
reverse-proxy notes.
