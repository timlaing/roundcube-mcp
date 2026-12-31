#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Synthetic CIMD integration flow (issue #57).
 *
 * Runs inside the isolated Roundcube container against its real database:
 * register-free HTTPS URL client_id -> consent -> authorization code ->
 * token exchange -> refresh token -> MCP bearer validation, plus verification
 * that URL client IDs persist in the widened schema. The CIMD document is
 * supplied by an injected fake fetcher, so no external network is contacted.
 *
 * Never touches real mail. Exits non-zero if any check fails.
 */

define('INSTALL_PATH', getenv('RC_ROOT') ?: '/var/www/html/');
require_once INSTALL_PATH . 'program/include/clisetup.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Auth\CimdFetcher;
use RoundcubeMcp\Auth\ClientIdMetadata;
use RoundcubeMcp\Auth\Repositories\ClientRepository;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Migrations;
use RoundcubeMcp\Storage\Repository;

const CLIENT_ID = 'https://client.example.test/oauth/client.json';
const REDIRECT_URI = 'http://127.0.0.1:8765/callback';
const USER_ID = '1';

$fail = static function (string $message): never {
    fwrite(STDERR, "CIMD probe failed: {$message}\n");
    exit(1);
};

$keyDir = sys_get_temp_dir() . '/rcmcp-cimd-probe-' . getmypid();
mkdir($keyDir, 0700, true);

try {
    $privateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if ($privateKey === false || !openssl_pkey_export($privateKey, $privatePem)) {
        $fail('could not generate synthetic private key');
    }
    $details = openssl_pkey_get_details($privateKey);
    if (!is_array($details) || !is_string($details['key'])) {
        $fail('could not derive synthetic public key');
    }
    file_put_contents($keyDir . '/private.key', $privatePem);
    file_put_contents($keyDir . '/public.key', $details['key']);
    file_put_contents($keyDir . '/encryption.key', \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString());
    foreach (glob($keyDir . '/*') ?: [] as $file) {
        chmod($file, 0600);
    }

    $rcmail = rcmail::get_instance();
    $pluginConfig = dirname(__DIR__) . '/config.inc.php';
    if (is_file($pluginConfig)) {
        $settings = [];
        include $pluginConfig;
        foreach ($settings as $key => $value) {
            $rcmail->config->set((string) $key, $value);
        }
    }
    $rcmail->config->set('roundcube_mcp_enabled', true);
    $rcmail->config->set('roundcube_mcp_allow_cimd', true);
    $rcmail->config->set('roundcube_mcp_oauth_key_dir', $keyDir);
    $rcmail->config->set('roundcube_mcp_public_base_url', 'https://mcp.example.test/plugins/roundcube_mcp');

    $config = new Config(static fn (string $key): mixed => $rcmail->config->get($key));
    if (!$config->allowCimd()) {
        $fail('CIMD config did not activate');
    }

    $repository = new Repository();
    $migrations = new Migrations(dirname(__DIR__) . '/SQL');
    $migrations->ensureSchema();
    if ($migrations->schemaVersion() !== Migrations::SCHEMA_VERSION) {
        $fail('schema version did not reach ' . Migrations::SCHEMA_VERSION);
    }
    if ($repository->getClientEntity(CLIENT_ID) !== null) {
        $fail('CIMD client_id must not have a database client row');
    }

    $fetcher = new class implements CimdFetcher {
        public function fetch(string $url): ?array
        {
            if ($url !== CLIENT_ID) {
                return null;
            }

            return [
                'document' => [
                    'client_id' => CLIENT_ID,
                    'client_name' => 'Synthetic CIMD Client',
                    'redirect_uris' => [REDIRECT_URI],
                    'grant_types' => ['authorization_code', 'refresh_token'],
                    'response_types' => ['code'],
                    'token_endpoint_auth_method' => 'none',
                ],
                'maxAge' => 60,
            ];
        }
    };

    $authorization = new Authorization($repository, $config, $fetcher);
    $server = $authorization->authorizationServer();
    $psr17 = new Psr17Factory();

    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    $query = http_build_query([
        'response_type' => 'code',
        'client_id' => CLIENT_ID,
        'redirect_uri' => REDIRECT_URI,
        'scope' => 'mail.read folders.read',
        'state' => 'cimd-synthetic-state',
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ]);

    $authRequest = $server->validateAuthorizationRequest(
        $psr17->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=authorize&' . $query)
    );
    if ($authRequest->getClient()->getIdentifier() !== CLIENT_ID
        || $authRequest->getClient()->getName() !== 'Synthetic CIMD Client'
    ) {
        $fail('valid authorization request did not resolve CIMD client');
    }

    // Explicit consent, as performed by the consent page in mcp.php.
    $repository->createGrant(USER_ID, CLIENT_ID, ['mail.read', 'folders.read'], 'INBOX', '');
    $authRequest->setUser(new \RoundcubeMcp\Auth\Entities\User());
    $authRequest->getUser()->setIdentifier(USER_ID);
    $authRequest->setAuthorizationApproved(true);

    $authResponse = $server->completeAuthorizationRequest($authRequest, new Response());
    $location = $authResponse->getHeaderLine('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $redirectParams);
    $code = (string) ($redirectParams['code'] ?? '');
    if ($code === '' || ($redirectParams['state'] ?? '') !== 'cimd-synthetic-state') {
        $fail('authorization code redirect missing or invalid: ' . $location);
    }

    $tokenRequest = $psr17->createServerRequest('POST', 'https://mcp.example.test/mcp.php?route=token')
        ->withParsedBody([
            'grant_type' => 'authorization_code',
            'client_id' => CLIENT_ID,
            'redirect_uri' => REDIRECT_URI,
            'code' => $code,
            'code_verifier' => $verifier,
        ]);
    $tokenResponse = $server->respondToAccessTokenRequest($tokenRequest, new Response());
    $tokens = json_decode((string) $tokenResponse->getBody(), true);
    if (!is_array($tokens) || !is_string($tokens['access_token'] ?? null) || !is_string($tokens['refresh_token'] ?? null)) {
        $fail('token exchange failed: ' . (string) $tokenResponse->getBody());
    }

    $mcpRequest = $psr17->createServerRequest('POST', 'http://mcp.example.test/mcp.php?route=mcp')
        ->withHeader('Host', 'mcp.example.test')
        ->withHeader('Authorization', 'Bearer ' . $tokens['access_token']);
    $validated = $authorization->resourceServer()->validateAuthenticatedRequest($mcpRequest);
    if ($validated->getAttribute('oauth_client_id') !== CLIENT_ID
        || (string) $validated->getAttribute('oauth_user_id') !== USER_ID
    ) {
        $fail('bearer token did not validate for CIMD client');
    }

    // MCP tool call with the bearer token issued to the CIMD client.
    $rpcBody = json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'roundcube_mcp_ping', 'arguments' => new stdClass()],
    ], JSON_THROW_ON_ERROR);
    $mcpToolRequest = $mcpRequest
        ->withHeader('Content-Type', 'application/json')
        ->withHeader('Accept', 'application/json, text/event-stream')
        ->withBody($psr17->createStream($rpcBody));
    $mcpToolResponse = (new \RoundcubeMcp\Mcp\Server($config))->handle($mcpToolRequest, USER_ID);
    if ($mcpToolResponse->getStatusCode() !== 200
        || !str_contains((string) $mcpToolResponse->getBody(), 'roundcube-mcp')
    ) {
        $fail('MCP tool call failed: ' . $mcpToolResponse->getStatusCode() . ' ' . (string) $mcpToolResponse->getBody());
    }

    // Disabled gate must still fail closed with the same fetcher.
    $disabledConfig = Config::fromArray(['roundcube_mcp_allow_cimd' => false]);
    $disabled = new ClientRepository(
        $repository,
        new ClientIdMetadata($disabledConfig, $fetcher, new \RoundcubeMcp\Auth\FileCimdCache($keyDir . '/cache'))
    );
    if ($disabled->getClientEntity(CLIENT_ID) !== null) {
        $fail('disabled CIMD gate resolved a client');
    }

    // Confirm URL client_id persisted in the widened tables.
    $db = $repository->db();
    foreach (['roundcube_mcp_grants', 'roundcube_mcp_access_tokens', 'roundcube_mcp_refresh_tokens'] as $table) {
        $result = $db->query('SELECT client_id FROM ' . $db->table_name($table) . ' WHERE client_id = ?', CLIENT_ID);
        $row = $result ? $db->fetch_assoc($result) : null;
        if (!is_array($row) || ($row['client_id'] ?? '') !== CLIENT_ID) {
            $fail('URL client_id not persisted in ' . $table);
        }
    }

    $repository->revokeAccess(USER_ID, CLIENT_ID);
    echo "CIMD synthetic integration flow OK (version {$migrations->schemaVersion()})\n";
} finally {
    foreach (glob($keyDir . '/*') ?: [] as $file) {
        @unlink($file);
    }
    foreach (glob($keyDir . '/cache/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($keyDir . '/cache');
    @rmdir($keyDir);
}
