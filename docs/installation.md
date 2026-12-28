# Installation

!!! warning "Pre-v1 preview"
The plugin is functional but has not completed the R14/R15 verification and
mandatory review gates. Do not deploy against a real mailbox until those gates
pass. Test with the synthetic Ubuntu 26.04.1 + Roundcube 1.6.11 replica in
`dev/vps/`.

## Requirements (verified on the synthetic replica)

- Ubuntu 26.04.1 LTS, Apache 2.4, PHP 8.5
- Roundcube 1.6.11 (see PHP 8.5 note below)
- MySQL/MariaDB, PostgreSQL or SQLite (Roundcube's existing database)
- HTTPS origin for the MCP OAuth endpoints

!!! note "PHP 8.5 and Roundcube 1.6.11"
Ubuntu 26.04 ships PHP 8.5, which defines `array_first()` natively. Roundcube
1.6.11 declares an unguarded polyfill of the same function and will crash with
`Cannot redeclare function array_first()`. Guard the polyfill in
`program/lib/Roundcube/bootstrap.php` with `if (!function_exists('array_first'))`
or upgrade Roundcube to a release that includes the fix. The synthetic replica
applies this guard automatically on boot.

## Steps

1. Back up Roundcube configuration, database and existing plugins.
2. Install the plugin into `<roundcube>/plugins/roundcube_mcp` via the release
   ZIP or Composer, and run `composer install --no-dev --optimize-autoloader`
   inside the plugin directory.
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
   at minimum `roundcube_mcp_enabled = true` and
   `roundcube_mcp_public_base_url` to the full HTTPS URL of the plugin directory
   (for example `https://mail.example.test/plugins/roundcube_mcp`), plus
   `roundcube_mcp_oauth_key_dir` and `roundcube_mcp_credential_key_file`.
5. Add `roundcube_mcp` to `$config['plugins']` in Roundcube's config.
6. On Apache with `mod_php`, enable `CGIPassAuth On` for the Roundcube directory
   so the `Authorization: Bearer ...` header reaches PHP. The bundled
   `.htaccess` denies direct access to all plugin files except `mcp.php` and
   static skin assets; for Nginx, add an equivalent deny rule.
7. Register each OAuth public PKCE client (for example Codex):

   ```sh
   ROUNDCUBE_ROOT=/var/www/roundcube php \
       plugins/roundcube_mcp/scripts/register-oauth-client.php \
       --client-id=codex --redirect-uri=http://127.0.0.1:8765/callback --name=Codex
   ```

   Redirect URIs must be HTTPS or an OAuth loopback URL.

8. In Roundcube Settings ▸ AI (MCP) access, enroll the explicitly authorized
   backend IMAP credential and review/revoke connected apps. The plugin never
   uses browser cookies or scrapes a webmail password; MCP requests authenticate
   with the enrolled backend credential.
9. Connect the MCP client to `<public_base_url>/mcp.php?route=mcp` and complete
   the OAuth browser login and consent flow.

## Synthetic replica and verification

SQLite variant:

```sh
cd dev/vps && docker compose up -d --build
python3 dev/seed-fixtures.py
python3 dev/vps/flow-test.py        # OAuth PKCE + consent + token + MCP tools/call
```

MySQL variant (matching a MySQL-backed VPS):

```sh
cd dev/vps
docker compose -f compose.yml -f compose.mysql.yml up -d --build
python3 dev/seed-fixtures.py
python3 dev/vps/flow-test.py
```

Both variants verify `list_folders` (hidden folders excluded), `list_messages`,
`get_message` and ungranted-scope denial for `list_contacts`.

Never install against a production mailbox for testing; use the synthetic
environment only.
