#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Register an OAuth public PKCE client for the MCP endpoint (roadmap R04/R07).
 *
 * Run inside the Roundcube installation with the plugin autoloader available:
 *   ROUNDCUBE_ROOT=/path/to/roundcube php /path/to/roundcube/plugins/roundcube_mcp/scripts/register-oauth-client.php \
 *       --client-id=codex --redirect-uri=http://127.0.0.1:8765/callback --name=Codex
 *
 * Only exact registered redirect URIs are accepted. Requires no secrets.
 */
define('INSTALL_PATH', rtrim(getenv('ROUNDCUBE_ROOT') ?: dirname(__DIR__, 3), '/') . '/');
require_once INSTALL_PATH . 'program/include/clisetup.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Migrations;
use RoundcubeMcp\Storage\Repository;

$opts = [];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
        [$key, $value] = explode('=', substr($arg, 2), 2);
        $opts[$key] = $value;
    }
}

$clientId = (string) ($opts['client-id'] ?? '');
$redirectUri = (string) ($opts['redirect-uri'] ?? '');
$name = (string) ($opts['name'] ?? $clientId);

if ($clientId === '' || $redirectUri === '' || !filter_var($redirectUri, FILTER_VALIDATE_URL)) {
    fwrite(STDERR, "Usage: register-oauth-client.php --client-id=ID --redirect-uri=https://... [--name=NAME]\n");
    exit(1);
}

if (!str_starts_with($redirectUri, 'https://')
    && !str_starts_with($redirectUri, 'http://127.0.0.1')
    && !str_starts_with($redirectUri, 'http://localhost')
) {
    fwrite(STDERR, "Redirect URI must be HTTPS or an OAuth loopback URL.\n");
    exit(1);
}

$rcmail = rcmail::get_instance();
$config = new Config(static fn (string $key): mixed => $rcmail->config->get($key));
$repository = new Repository();
(new Migrations(dirname(__DIR__) . '/SQL'))->ensureSchema();

$repository->upsertClient($clientId, $name, $redirectUri, false, null);

echo "Registered public PKCE client: {$clientId} -> {$redirectUri}\n";
