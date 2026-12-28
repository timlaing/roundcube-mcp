#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Generate the protected key material required by the plugin (roadmap R04/R05).
 *
 * Usage:
 *   php scripts/generate-keys.php /etc/roundcube-mcp/keys /etc/roundcube-mcp/credential.key
 *
 * Both paths must be outside the web root. Files are created with 0600 perms.
 */
require_once dirname(__DIR__) . '/vendor/autoload.php';

$argv = $argv ?? [];
$keyDir = $argv[1] ?? '';
$credentialKey = $argv[2] ?? '';

if ($keyDir === '' || $credentialKey === '') {
    fwrite(STDERR, "Usage: generate-keys.php <oauth_key_dir> <credential_key_file>\n");
    exit(1);
}

foreach ([$keyDir, dirname($credentialKey)] as $dir) {
    if (is_file($dir) || (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir))) {
        fwrite(STDERR, "Cannot create directory: {$dir}\n");
        exit(1);
    }
}

$res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
if ($res === false) {
    fwrite(STDERR, "Failed to generate RSA key.\n");
    exit(1);
}

if (!openssl_pkey_export($res, $private) || !openssl_pkey_export_to_file($res, $keyDir . '/private.key')) {
    fwrite(STDERR, "Failed to export private key.\n");
    exit(1);
}

$details = openssl_pkey_get_details($res);
if (!is_array($details) || !isset($details['key'])) {
    fwrite(STDERR, "Failed to export public key.\n");
    exit(1);
}

$write = static function (string $path, string $contents): void {
    if (file_put_contents($path, $contents, LOCK_EX) === false || !chmod($path, 0600)) {
        fwrite(STDERR, "Failed to write key: {$path}\n");
        exit(1);
    }
};

$write($keyDir . '/private.key', $private);
$write($keyDir . '/public.key', $details['key']);
$write($keyDir . '/encryption.key', \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString() . "\n");
$write($credentialKey, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)) . "\n");

echo "Generated OAuth keys in {$keyDir} and credential key at {$credentialKey}\n";
