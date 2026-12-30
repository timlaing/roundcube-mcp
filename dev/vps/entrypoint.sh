#!/usr/bin/env bash
# Configure the synthetic Ubuntu 26.04.1 / Roundcube 1.6.11 replica.
set -euo pipefail

RC_ROOT=/var/www/roundcube
PLUGIN_DIR="${RC_ROOT}/plugins/roundcube_mcp"

DB_TYPE="${VPS_DB_TYPE:-sqlite}"
if [ "${DB_TYPE}" = "mysql" ]; then
    DSN='mysql://roundcube:roundcube-synthetic-pw@db/roundcube'
else
    DSN='sqlite:////var/roundcube/db/roundcube.sqlite'
fi

cat > "${RC_ROOT}/config/config.inc.php" <<PHP
<?php
\$config = [];
\$config['db_dsnw'] = '${DSN}';
\$config['default_host'] = 'greenmail:3143';
\$config['default_port'] = 3143;
\$config['smtp_host'] = 'mailpit:1025';
\$config['smtp_user'] = '';
\$config['smtp_pass'] = '';
\$config['username_domain'] = 'example.test';
\$config['plugins'] = ['archive', 'zipdownload', 'roundcube_mcp'];
\$config['skin'] = 'elastic';
\$config['enable_installer'] = false;
# Synthetic-only plugin settings: HTTPS-looking public base URL for discovery
# tests, with the local HTTP port so Host checks match the replica.
\$config['roundcube_mcp_enabled'] = true;
\$config['roundcube_mcp_read_only'] = false;
\$config['roundcube_mcp_allow_send'] = true;
\$config['roundcube_mcp_allow_contacts'] = true;
\$config['roundcube_mcp_allow_attachments'] = true;
\$config['roundcube_mcp_send_limit_per_hour'] = 2;
\$config['roundcube_mcp_hidden_folders'] = ['Private/Nested'];
\$config['roundcube_mcp_public_base_url'] = 'https://127.0.0.1:${VPS_HTTPS_PORT:-8443}/plugins/roundcube_mcp';
\$config['roundcube_mcp_oauth_key_dir'] = '/etc/roundcube-mcp/keys';
\$config['roundcube_mcp_credential_key_file'] = '/etc/roundcube-mcp/credential.key';
PHP

chown www-data:www-data "${RC_ROOT}/config/config.inc.php"
mkdir -p /var/roundcube/db
chown -R www-data:www-data /var/roundcube/db

# Generate synthetic key material inside the container if absent.
if [ ! -f /etc/roundcube-mcp/credential.key ]; then
    php "${PLUGIN_DIR}/scripts/generate-keys.php" /etc/roundcube-mcp/keys /etc/roundcube-mcp/credential.key
    COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir="${PLUGIN_DIR}" \
        --no-dev --no-interaction --optimize-autoloader --no-progress
fi

# Allow the web server to read generated key material.
if [ -d /etc/roundcube-mcp ]; then
    chown -R root:www-data /etc/roundcube-mcp
    chmod 0750 /etc/roundcube-mcp /etc/roundcube-mcp/keys
    chmod 0640 /etc/roundcube-mcp/credential.key /etc/roundcube-mcp/keys/*
fi

# Install production dependencies inside the mounted plugin if not present.
if [ -f "${PLUGIN_DIR}/composer.json" ] && [ ! -f "${PLUGIN_DIR}/vendor/autoload.php" ]; then
    COMPOSER_ALLOW_SUPERUSER=1 composer install --working-dir="${PLUGIN_DIR}" \
        --no-dev --no-interaction --optimize-autoloader --no-progress
fi

# Ubuntu 26.04 ships PHP 8.5, which defines array_first() natively.
# Roundcube 1.6.11 declares an unguarded polyfill; guard it so 1.6.11 runs
# on PHP 8.5 exactly as a patched production 1.6.11 install would.
BOOTSTRAP="${RC_ROOT}/program/lib/Roundcube/bootstrap.php"
if ! grep -q "function_exists('array_first')" "${BOOTSTRAP}"; then
    php -r '
        $p = "/var/www/roundcube/program/lib/Roundcube/bootstrap.php";
        $s = file_get_contents($p);
        $old = "function array_first(\$array)\n{\n    if (is_array(\$array)) {\n        reset(\$array);\n        foreach (\$array as \$element) {\n            return \$element;\n        }\n    }\n}";
        $new = "if (!function_exists(\x27array_first\x27)) {\n" . $old . "\n}";
        if (strpos($s, $old) === false) { fwrite(STDERR, "array_first polyfill not found\n"); exit(1); }
        file_put_contents($p, str_replace($old, $new, $s));
    '
fi

if [ "${DB_TYPE}" = "mysql" ]; then
    # Synthetic replica: reset the MySQL schema on every boot.
    php "${RC_ROOT}/bin/initdb.sh" --dir "${RC_ROOT}/SQL"
else
    # Roundcube 1.6 auto-initialises an empty SQLite file on first connection.
    rm -f /var/roundcube/db/roundcube.sqlite
    touch /var/roundcube/db/roundcube.sqlite
    chown www-data:www-data /var/roundcube/db/roundcube.sqlite
fi

# Synthetic fixture: register Codex public client and enroll alice's credential.
ROUNDCUBE_ROOT=/var/www/roundcube php "${PLUGIN_DIR}/scripts/register-oauth-client.php" \
    --client-id=codex --redirect-uri=http://127.0.0.1:8765/callback --name=Codex
php -r '
    define("INSTALL_PATH", "/var/www/roundcube/");
    require_once INSTALL_PATH . "program/include/clisetup.php";
    require_once "/var/www/roundcube/plugins/roundcube_mcp/vendor/autoload.php";
    $rcmail = rcmail::get_instance();
    $config = RoundcubeMcp\Config::fromArray([
        "roundcube_mcp_credential_key_file" => "/etc/roundcube-mcp/credential.key",
    ]);
    $repo = new RoundcubeMcp\Storage\Repository();
    (new RoundcubeMcp\Storage\Migrations("/var/www/roundcube/plugins/roundcube_mcp/SQL"))->ensureSchema();
    $credentials = new RoundcubeMcp\Auth\Credentials($repo, $config);
    $credentials->store("1", "alice@example.test", "alice-pw");
    $credentials->store("2", "bob@example.test", "bob-pw");
    foreach ([1 => "alice@example.test", 2 => "bob@example.test"] as $uid => $email) {
        $check = $rcmail->db->query("SELECT identity_id FROM " . $rcmail->db->table_name("identities") . " WHERE user_id = ? AND del = 0", $uid);
        if (!$rcmail->db->num_rows($check)) {
            $rcmail->db->query(
                "INSERT INTO " . $rcmail->db->table_name("identities")
                . " (user_id, changed, standard, name, email) VALUES (?, ?, 1, ?, ?)",
                $uid,
                date("Y-m-d H:i:s"),
                $email,
                $email
            );
        }
    }
'

# Genuine local HTTPS for the enabled replica: synthetic CA + server cert.
TLS_DIR=/etc/roundcube-mcp/tls
mkdir -p "${TLS_DIR}"
if [ ! -f "${TLS_DIR}/ca.crt" ]; then
    openssl genrsa -out "${TLS_DIR}/ca.key" 2048 >/dev/null 2>&1
    openssl req -x509 -new -nodes -key "${TLS_DIR}/ca.key" -sha256 -days 365 \
        -subj "/CN=Roundcube MCP Synthetic CA" \
        -addext "basicConstraints=critical,CA:TRUE" \
        -addext "keyUsage=critical,keyCertSign,cRLSign" \
        -out "${TLS_DIR}/ca.crt" >/dev/null 2>&1
    openssl genrsa -out "${TLS_DIR}/server.key" 2048 >/dev/null 2>&1
    openssl req -new -key "${TLS_DIR}/server.key" -out "${TLS_DIR}/server.csr" \
        -subj "/CN=127.0.0.1" >/dev/null 2>&1
    printf 'subjectAltName=IP:127.0.0.1,DNS:localhost\n' > "${TLS_DIR}/san.cnf"
    openssl x509 -req -in "${TLS_DIR}/server.csr" -CA "${TLS_DIR}/ca.crt" \
        -CAkey "${TLS_DIR}/ca.key" -CAcreateserial -out "${TLS_DIR}/server.crt" \
        -days 365 -sha256 -extfile "${TLS_DIR}/san.cnf" >/dev/null 2>&1
fi
chown -R root:www-data "${TLS_DIR}"
chmod 0750 "${TLS_DIR}"
chmod 0640 "${TLS_DIR}"/*.key "${TLS_DIR}"/*.crt

a2enmod ssl >/dev/null 2>&1 || true
cat > /etc/apache2/sites-available/roundcube-mcp-ssl.conf <<'APACHE'
<IfModule mod_ssl.c>
<VirtualHost *:443>
    DocumentRoot /var/www/roundcube
    <Directory /var/www/roundcube>
        AllowOverride All
        Require all granted
        CGIPassAuth On
    </Directory>
    SSLEngine on
    SSLCertificateFile /etc/roundcube-mcp/tls/server.crt
    SSLCertificateKeyFile /etc/roundcube-mcp/tls/server.key
APACHE
cat "${PLUGIN_DIR}/apache/well-known.conf" >> /etc/apache2/sites-available/roundcube-mcp-ssl.conf
cat >> /etc/apache2/sites-available/roundcube-mcp-ssl.conf <<'APACHE'
</VirtualHost>
</IfModule>
APACHE
a2ensite roundcube-mcp-ssl >/dev/null 2>&1 || true
# ports.conf already defines Listen 443 inside <IfModule ssl_module>, which is
# active because mod_ssl is enabled above. Do not add a duplicate listener.
# Route standard RFC 8414 / RFC 9728 well-known URLs through the existing
# Roundcube Apache vhost (no extra daemon or service).
VHOST=/etc/apache2/sites-available/000-default.conf
if ! grep -q 'roundcube-mcp-well-known-rules' "$VHOST"; then
    awk -v snippet="${PLUGIN_DIR}/apache/well-known.conf" '
        /<\/VirtualHost>/ { while ((getline line < snippet) > 0) print line; close(snippet) }
        { print }
    ' "$VHOST" > "${VHOST}.tmp" && mv "${VHOST}.tmp" "$VHOST"
fi

exec apache2ctl -D FOREGROUND
