<?php

declare(strict_types=1);

use RoundcubeMcp\Config;

/**
 * Narrow MCP endpoint (roadmap R03 scaffold; transport and OAuth in R04).
 *
 * Boots Roundcube in its own request context without relying on a browser
 * cookie or touching another user's session. Until R04 lands it answers with a
 * fail-closed JSON response - it never touches mail.
 */

define('INSTALL_PATH', dirname(__DIR__, 2) . '/');
require_once INSTALL_PATH . 'program/include/iniset.php';

$autoload = __DIR__ . '/vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

/** @var rcmail $rcmail */
$rcmail = rcmail::get_instance();

header('Content-Type: application/json; charset=utf-8');

if (!class_exists(Config::class)) {
    http_response_code(500);
    echo json_encode(
        ['error' => 'plugin_incomplete', 'message' => 'Dependencies are not installed.'],
        JSON_THROW_ON_ERROR
    );
    exit;
}

$config = new Config(static fn (string $key): mixed => $rcmail->config->get($key));

if (!$config->enabled()) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found'], JSON_THROW_ON_ERROR);
    exit;
}

// R04 replaces this with OAuth bearer validation and Streamable HTTP handling.
http_response_code(501);
echo json_encode(
    [
        'error' => 'not_implemented',
        'message' => 'MCP transport arrives in roadmap R04.',
    ],
    JSON_THROW_ON_ERROR
);
