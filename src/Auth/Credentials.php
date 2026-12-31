<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Exception\PluginException;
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
    private const WHERE_USER = ' WHERE user_id = ?';
    private const WHERE_USER_CLIENT = ' WHERE user_id = ? AND client_id = ?';
    private const UPDATE = 'UPDATE ';
    private const INSERT = 'INSERT INTO ';
    private const DELETE = 'DELETE FROM ';

    public function __construct(
        private readonly Repository $repository,
        private readonly Config $config,
    ) {
    }

    /**
     * Store an encrypted backend credential for a user.
     *
     * @throws PluginException if the key is missing/invalid or encryption fails.
     */
    public function store(string $userId, string $backendUser, string $secret): void
    {
        if ($userId === '' || $backendUser === '' || $secret === '') {
            throw new PluginException('Invalid credential input.');
        }

        $key = $this->key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($secret, $nonce, $key);

        $db = $this->repository->db();
        $now = date('Y-m-d H:i:s');
        $existing = $db->query(
            'SELECT user_id FROM ' . $db->table_name('roundcube_mcp_credentials') . self::WHERE_USER,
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
        $row = $userId === '' ? null : $this->fetchRow($userId);
        if ($row === null) {
            return null;
        }

        $cipher = $this->decodeField($row['secret'] ?? null);
        $nonce = $this->decodeField($row['nonce'] ?? null);
        $backendUser = (string) ($row['backend_user'] ?? '');

        if ($cipher === null || $nonce === null) {
            return null;
        }

        try {
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->key());
        } catch (SodiumException $e) {
            $plain = false;
        }

        return $plain === false ? null : ['backend_user' => $backendUser, 'secret' => $plain];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchRow(string $userId): ?array
    {
        $db = $this->repository->db();
        $result = $db->query(
            'SELECT backend_user, secret, nonce FROM '
            . $db->table_name('roundcube_mcp_credentials')
            . self::WHERE_USER,
            $userId
        );

        $row = $result ? $db->fetch_assoc($result) : null;

        return is_array($row) ? $row : null;
    }

    private function decodeField(mixed $value): ?string
    {
        $raw = is_resource($value) ? stream_get_contents($value) : $value;
        if (!is_string($raw)) {
            return null;
        }

        $decoded = base64_decode($raw, true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * Store a backend credential derived from the authenticated Roundcube
     * session at OAuth consent time, bound to one user/client pair.
     *
     * @throws PluginException if inputs or the encryption key are invalid.
     */
    public function storeForClient(
        string $userId,
        string $clientId,
        string $backendUser,
        string $secret,
        string $host
    ): void {
        if ($userId === '' || $clientId === '' || $backendUser === '' || $secret === '' || $host === '') {
            throw new PluginException('Invalid session backend credential input.');
        }

        $key = $this->key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($secret, $nonce, $key);
        $db = $this->repository->db();
        $now = date('Y-m-d H:i:s');
        $table = $db->table_name('roundcube_mcp_client_backends');
        $existing = $db->query(
            'SELECT user_id FROM ' . $table . self::WHERE_USER_CLIENT,
            $userId,
            $clientId
        );

        if ($existing && is_array($db->fetch_assoc($existing))) {
            $db->query(
                self::UPDATE . $table .
                ' SET backend_user = ?, backend_host = ?, secret = ?, nonce = ?, updated_at = ?'
                . self::WHERE_USER_CLIENT,
                $backendUser,
                $host,
                base64_encode($cipher),
                base64_encode($nonce),
                $now,
                $userId,
                $clientId
            );
        } else {
            $db->query(
                self::INSERT . $table .
                ' (user_id, client_id, backend_user, backend_host, secret, nonce, created_at, updated_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                $userId,
                $clientId,
                $backendUser,
                $host,
                base64_encode($cipher),
                base64_encode($nonce),
                $now,
                $now
            );
        }
    }

    /**
     * @return array{backend_user: string, secret: string, host: string}|null
     */
    public function retrieveForClient(string $userId, string $clientId): ?array
    {
        $row = null;
        if ($userId !== '' && $clientId !== '') {
            $db = $this->repository->db();
            $result = $db->query(
                'SELECT backend_user, backend_host, secret, nonce FROM '
                . $db->table_name('roundcube_mcp_client_backends') . self::WHERE_USER_CLIENT,
                $userId,
                $clientId
            );
            $candidate = $result ? $db->fetch_assoc($result) : null;
            $row = is_array($candidate) ? $candidate : null;
        }

        $cipher = is_array($row) ? $this->decodeField($row['secret'] ?? null) : null;
        $nonce = is_array($row) ? $this->decodeField($row['nonce'] ?? null) : null;
        $backendUser = is_array($row) ? (string) ($row['backend_user'] ?? '') : '';
        $host = is_array($row) ? (string) ($row['backend_host'] ?? '') : '';
        if ($cipher === null || $nonce === null || $backendUser === '' || $host === '') {
            return null;
        }

        try {
            $plain = sodium_crypto_secretbox_open($cipher, $nonce, $this->key());
        } catch (SodiumException) {
            $plain = false;
        }

        return $plain === false ? null : ['backend_user' => $backendUser, 'secret' => $plain, 'host' => $host];
    }

    public function deleteForClient(string $userId, string $clientId): void
    {
        if ($userId === '' || $clientId === '') {
            return;
        }

        $db = $this->repository->db();
        $db->query(
            self::DELETE . $db->table_name('roundcube_mcp_client_backends') . self::WHERE_USER_CLIENT,
            $userId,
            $clientId
        );
    }

    public function deleteAllForUser(string $userId): void
    {
        if ($userId === '') {
            return;
        }

        $db = $this->repository->db();
        $db->query(
            self::DELETE . $db->table_name('roundcube_mcp_client_backends') . self::WHERE_USER,
            $userId
        );
    }

    public function revoke(string $userId): void
    {
        if ($userId === '') {
            return;
        }

        $db = $this->repository->db();
        $db->query(
            self::DELETE . $db->table_name('roundcube_mcp_credentials') . self::WHERE_USER,
            $userId
        );
        $this->deleteAllForUser($userId);
    }

    public function hasCredential(string $userId): bool
    {
        return $this->retrieve($userId) !== null;
    }

    /**
     * @throws PluginException if the key is missing or invalid.
     */
    private function key(): string
    {
        $file = $this->config->credentialKeyFile();
        $candidates = [];

        if ($file !== '' && is_file($file) && is_readable($file)) {
            $candidates[] = (string) file_get_contents($file);
        }

        $env = getenv('ROUNDCUBE_MCP_CREDENTIAL_KEY');
        if (is_string($env) && $env !== '') {
            $candidates[] = $env;
        }

        foreach ($candidates as $candidate) {
            $key = $this->normalizeKey($candidate);
            if ($key !== null) {
                return $key;
            }
        }

        throw new PluginException('Credential encryption key is not configured.');
    }

    private function normalizeKey(string $candidate): ?string
    {
        if (strlen($candidate) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            return $candidate;
        }

        $decoded = base64_decode($candidate, true);

        return is_string($decoded) && strlen($decoded) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            ? $decoded
            : null;
    }
}
