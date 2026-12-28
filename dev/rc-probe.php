#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Native-context probe (roadmap R03).
 *
 * Runs in the Roundcube CLI SAPI: no browser, cookie or webmail session is
 * involved. It logs in an explicitly authorized synthetic user from the R02
 * fixture environment, then proves native database, storage, contacts and
 * SMTP access plus the plugin migration structure.
 *
 * Usage (inside the Roundcube container):
 *   php /var/www/html/plugins/roundcube_mcp/dev/rc-probe.php
 *
 * Exits non-zero if any check fails. Never touches real mail.
 */

define('INSTALL_PATH', getenv('RC_ROOT') ?: '/var/www/html/');
require_once INSTALL_PATH . 'program/include/clisetup.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use RoundcubeMcp\Storage\Migrations;

/** @var rcmail $rcmail */
const ALICE = 'alice@example.test';
const ALICE_PASSWORD = 'alice-pw'; // NOSONAR - synthetic fixture credential, not a secret

$rcmail = rcmail::get_instance();

// Load plugin-level config for the CLI context (web requests load it via init()).
$pluginConfig = dirname(__DIR__) . '/config.inc.php';
if (is_file($pluginConfig)) {
    $config = [];
    include $pluginConfig;
    foreach ($config as $key => $value) {
        $rcmail->config->set((string) $key, $value);
    }
}

$results = [];

/**
 * @param callable(): (bool|array<string, mixed>) $check
 */
$run = static function (string $name, callable $check) use (&$results): void {
    try {
        $value = $check();
        $ok = is_array($value) ? (bool) ($value['ok'] ?? false) : $value === true;
        $results[$name] = ['ok' => $ok] + (is_array($value) ? $value : []);
    } catch (Throwable $exception) {
        $results[$name] = ['ok' => false, 'error' => $exception->getMessage()];
    }
};

// Dedicated context: CLI SAPI, no web session started, no browser cookie.
$results['context'] = [
    'sapi' => PHP_SAPI,
    'session_status' => session_status(),
    'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? null,
];

$run('db', static function () use ($rcmail): bool {
    $db = $rcmail->get_dbh();
    $db->db_connect('w');

    return $db->is_connected();
});

$run('migrations', static function (): array {
    $migrations = new Migrations(dirname(__DIR__) . '/SQL');
    $migrations->ensureSchema();
    $migrations->ensureSchema(); // must be idempotent

    return ['ok' => true, 'version' => $migrations->schemaVersion()];
});

$run('login', static fn (): bool => $rcmail->login(ALICE, ALICE_PASSWORD, 'greenmail:3143'));

$run('storage', static function () use ($rcmail): array {
    $storage = $rcmail->get_storage();
    $folders = $storage->list_folders();

    return ['ok' => count($folders) > 0, 'folders' => count($folders)];
});

$run('contacts', static function () use ($rcmail): array {
    $book = $rcmail->get_address_book(0, true);
    if (!$book) {
        return ['ok' => false, 'error' => 'no writable address book'];
    }

    $book->insert(['name' => 'Synthetic Probe Contact', 'email:home' => 'probe@example.test']);
    $found = $book->search('email', 'probe@example.test');

    return ['ok' => $found->count >= 1, 'count' => $found->count];
});

$run('smtp', static function () use ($rcmail): bool {
    // The fixture config leaves smtp_user empty: the local sink accepts mail
    // without authentication.
    $rcmail->smtp_init(true);
    $sent = $rcmail->smtp->send_mail(
        ALICE,
        ['bob@example.test'],
        ['Subject' => 'R03 native SMTP probe', 'From' => ALICE, 'To' => 'bob@example.test'],
        'Synthetic probe body - no real mail.'
    );
    $rcmail->smtp->disconnect();

    return (bool) $sent;
});

echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;

foreach ($results as $name => $result) {
    if ($name !== 'context' && empty($result['ok'])) {
        exit(1);
    }
}

exit(0);
