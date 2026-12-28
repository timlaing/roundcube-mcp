<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;
use RuntimeException;
use SodiumException;

/**
 * Encrypted backend credential storage and retrieval (roadmap R05).
 *
 * Uses libsodium secretbox (XSalsa20-Poly1305) with a unique random nonce per
 * record. The key is read from a permission-restricted file outside the web
 * root (or ROUNDCUBE_MCP_CREDENTIAL_KEY env var for tests). No cleartext
 * credential is ever persisted or logged.
 */
final class Credentials
{
    public function __construct(
        private readonly Repository $repository,
        private readonly Config $config,
    ) {
    }

    /**
     * Store an encrypted backend credential for a user.
     *
     * @throws RuntimeException if the key is missing/invalid or encryption fails.
     */
    public function store(string $userId, string $backendUser, string $secret): void
    {
        if ($userId === '' || $backendUser === '' || $secret === '') {
            throw new RuntimeException('Invalid credential input.');
        }

        $key = $this->key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($secret, $nonce, $key);

        $db = $this->repository->db();
        $now = date('Y-m-d H:i:s');
        $existing = $db->query(
            'SELECT user_id FROM ' . $db->table_name('roundcube_mcp_credentials') . ' WHERE user_id = ?',
            $userId
        );
        $row = $existing ? $db->fetch_assoc($existing) : null;

        if (is_array($row)) {
            $db->query(
                'UPDATE ' . $db->table_name('roundcube_mcp_credentials')
                . ' SET backend_user = ?, secret = ?, nonce = ?, key_version = 1, updated_at = ? WHERE user_id = ?',
                $backendUser,
                base64_encode($cipher),
                base64_encode($nonce),
                $now,
                $userId
            );
        } else {
            $db->query(
                'INSERT INTO ' . $db->table_name('roundcube_mcp_credentials')
                . ' (user_id, backend_user, secret, nonce, key_version, '
                . 'created_at, updated_at) VALUES (?, ?, ?, ?, 1, ?, ?)',
                $userId,
                $backendUser,
                base64_encode($cipher),
                base64_encode($nonce),
                $now,
                $now
            );
        }
    }

    /**
     * Retrieve and decrypt a backend credential for a user.
     *
     * @return array{backend_user: string, secret: string}|null
     */
    public function retrieve(string $userId): ?array
    {
        if ($userId === '') {
            return null;
        }

        $db = $this->repository->db();
        $result = $db->query(
            'SELECT backend_user, secret, nonce FROM '
            . $db->table_name('roundcube_mcp_credentials')
            . ' WHERE user_id = ?',
            $userId
        );

        if (!$result) {
            return null;
        }

        $row = $db->fetch_assoc($result);
        if (!is_array($row)) {
            return null;
        }

        $backendUser = (string) ($row['backend_user'] ?? '');
        $cipher = $row['secret'] ?? null;
        $nonce = $row['nonce'] ?? null;

        if (!is_string($cipher) && !is_resource($cipher)) {
            return null;
        }
        if (!is_string($nonce) && !is_resource($nonce)) {
            return null;
        }

        $cipher = is_resource($cipher) ? stream_get_contents($cipher) : $cipher;
        $nonce = is_resource($nonce) ? stream_get_contents($nonce) : $nonce;

        if (!is_string($cipher) || !is_string($nonce)) {
            return null;
        }

        $cipher = base64_decode($cipher, true);
        $nonce = base64_decode($nonce, true);
        if ($cipher === false || $nonce === false) {
            return null;
        }

        $key = $this->key();

        try {
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
        } catch (SodiumException $e) {
            return null;
        }

        if ($plain === false) {
            return null;
        }

        return ['backend_user' => $backendUser, 'secret' => $plain];
    }

    public function revoke(string $userId): void
    {
        if ($userId === '') {
            return;
        }

        $db = $this->repository->db();
        $db->query(
            'DELETE FROM ' . $db->table_name('roundcube_mcp_credentials') . ' WHERE user_id = ?',
            $userId
        );
    }

    public function hasCredential(string $userId): bool
    {
        return $this->retrieve($userId) !== null;
    }

    /**
     * @throws RuntimeException if the key is missing or invalid.
     */
    private function key(): string
    {
        $file = $this->config->credentialKeyFile();
        if ($file !== '' && is_file($file) && is_readable($file)) {
            $contents = (string) file_get_contents($file);

            if (strlen($contents) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $contents;
            }

            // Allow base64-encoded keys.
            $decoded = base64_decode($contents, true);
            if (is_string($decoded) && strlen($decoded) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $decoded;
            }
        }

        $env = getenv('ROUNDCUBE_MCP_CREDENTIAL_KEY');
        if (is_string($env) && $env !== '') {
            if (strlen($env) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $env;
            }

            $decoded = base64_decode($env, true);
            if (is_string($decoded) && strlen($decoded) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
                return $decoded;
            }
        }

        throw new RuntimeException('Credential encryption key is not configured.');
    }
}
