#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Synthetic test helper: mint an expired RS256 access token signed with the
 * stack's real OAuth private key, so the HTTP resource server's JWT expiry
 * validation is exercised without sleeping or touching production code.
 *
 * Prints only the token to stdout; never prints key material. Development and
 * integration testing only (synthetic stack, no real mail).
 */

define('INSTALL_PATH', '/var/www/roundcube/');
require_once INSTALL_PATH . 'program/include/clisetup.php';
require_once '/var/www/roundcube/plugins/roundcube_mcp/vendor/autoload.php';

use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;

$rcmail = rcmail::get_instance();
$config = new \RoundcubeMcp\Config(static fn (string $key): mixed => $rcmail->config->get($key));
$keyDir = $config->oauthKeyDir();
$privateKeyFile = $keyDir !== '' ? $keyDir . '/private.key' : '';
if ($privateKeyFile === '' || !is_file($privateKeyFile) || !is_readable($privateKeyFile)) {
    fwrite(STDERR, "OAuth private key unavailable\n");
    exit(1);
}

$now = new DateTimeImmutable('now');
$jwtConfig = Configuration::forAsymmetricSigner(
    new Sha256(),
    InMemory::plainText((string) file_get_contents($privateKeyFile)),
    InMemory::plainText('empty', 'empty')
);

$token = $jwtConfig->builder()
    ->permittedFor('codex')
    ->identifiedBy(bin2hex(random_bytes(16)))
    ->issuedAt($now->modify('-3600 seconds'))
    ->canOnlyBeUsedAfter($now->modify('-3600 seconds'))
    ->expiresAt($now->modify('-60 seconds'))
    ->relatedTo('1')
    ->withClaim('scopes', ['mail.read', 'folders.read'])
    ->getToken($jwtConfig->signer(), $jwtConfig->signingKey());

echo $token->toString(), "\n";
