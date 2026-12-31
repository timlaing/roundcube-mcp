<?php

declare(strict_types=1);

namespace RoundcubeMcp\Storage;

use RoundcubeMcp\Auth\Entities\AccessToken as AccessTokenEntity;
use RoundcubeMcp\Auth\Entities\AuthCode as AuthCodeEntity;
use RoundcubeMcp\Auth\Entities\Client as ClientEntity;
use RoundcubeMcp\Auth\Entities\RefreshToken as RefreshTokenEntity;
use RoundcubeMcp\Auth\Entities\Scope as ScopeEntity;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Auth\Entities\User as UserEntity;
use DateTimeImmutable;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Entities\ScopeEntityInterface;
use League\OAuth2\Server\Entities\UserEntityInterface;
use RuntimeException;

/**
 * Persistence boundary over the existing Roundcube database connection.
 *
 * Roundcube's rcube_db handle is obtained lazily through rcmail_utils so the
 * same connection, table prefix and transaction support are reused. All SQL is
 * parameterized.
 */
final class Repository // NOSONAR - single persistence boundary for a small plugin
{
    private const INSERT = 'INSERT INTO ';
    private const UPDATE = 'UPDATE ';
    private const DELETE = 'DELETE FROM ';
    private const WHERE_USER = ' WHERE user_id = ?';
    private const WHERE_USER_CLIENT = ' WHERE user_id = ? AND client_id = ?';
    private const TIMESTAMP_FORMAT = 'Y-m-d H:i:s';
    private const WHERE_TOKEN = ' WHERE token_id = ?';
    private const SELECT_REVOKED = 'SELECT revoked FROM ';
    private const REVOKE_FOR_USER = ' SET revoked = 1 WHERE user_id = ?';
    private const REVOKE_FOR_USER_CLIENT = ' SET revoked = 1 WHERE user_id = ? AND client_id = ?';

    /** @var callable(): \rcube_db */
    private $dbProvider;

    /**
     * @param callable(): \rcube_db|null $dbProvider Override for tests.
     */
    public function __construct(?callable $dbProvider = null)
    {
        $this->dbProvider = $dbProvider ?? static fn (): \rcube_db => \rcmail_utils::db();
    }

    public function db(): \rcube_db
    {
        $provider = $this->dbProvider;

        return $provider();
    }

    public function table(string $name): string
    {
        return $this->db()->table_name($name);
    }

    // ---- clients ----

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
    {
        $db = $this->db();
        $result = $db->query(
            'SELECT client_id, client_secret, redirect_uri, name, is_confidential FROM '
            . $db->table_name('roundcube_mcp_clients') .
            ' WHERE client_id = ?',
            $clientIdentifier
        );

        $row = $result ? $db->fetch_assoc($result) : null;
        if (!is_array($row) || !isset($row['client_id']) || !is_string($row['client_id']) || $row['client_id'] === '') {
            return null;
        }

        $client = new ClientEntity();
        $client->setIdentifier($row['client_id']);
        $client->setNameValue((string) ($row['name'] ?? ''));
        $client->setRedirectUriValue((string) $row['redirect_uri']);
        $client->setConfidential((bool) ($row['is_confidential'] ?? false));

        return $client;
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        $client = $grantType === '' ? null : $this->getClientEntity($clientIdentifier);
        $valid = $client instanceof ClientEntityInterface;

        // Confidential clients must present a matching secret.
        if ($valid && $client->isConfidential()) {
            $stored = $clientSecret === null ? null : $this->clientSecretHash($clientIdentifier);
            $valid = $stored !== null && password_verify((string) $clientSecret, $stored);
        }

        return $valid;
    }

    private function clientSecretHash(string $clientIdentifier): ?string
    {
        $db = $this->db();
        $result = $db->query(
            'SELECT client_secret FROM ' . $db->table_name('roundcube_mcp_clients') . ' WHERE client_id = ?',
            $clientIdentifier
        );

        if (!$result) {
            return null;
        }

        $row = $db->fetch_assoc($result);

        return is_array($row) && isset($row['client_secret']) && is_string($row['client_secret'])
            ? $row['client_secret']
            : null;
    }

    /**
     * @param string|string[] $redirectUri
     */
    public function upsertClient(
        string $clientId,
        string $name,
        string|array $redirectUri,
        bool $confidential = false,
        ?string $secretHash = null
    ): void {
        $db = $this->db();
        $redirect = is_array($redirectUri) ? implode(' ', $redirectUri) : $redirectUri;
        $existing = $this->getClientEntity($clientId);

        if ($existing === null) {
            $db->query(
                self::INSERT
                . $db->table_name('roundcube_mcp_clients') .
                ' (client_id, client_secret, redirect_uri, name, is_confidential) VALUES (?, ?, ?, ?, ?)',
                $clientId,
                $secretHash,
                $redirect,
                $name,
                $confidential ? 1 : 0
            );
        } else {
            $db->query(
                self::UPDATE
                . $db->table_name('roundcube_mcp_clients') .
                ' SET client_secret = ?, redirect_uri = ?, name = ?, is_confidential = ? WHERE client_id = ?',
                $secretHash,
                $redirect,
                $name,
                $confidential ? 1 : 0,
                $clientId
            );
        }
    }

    // ---- scopes ----

    public function getScopeEntityByIdentifier(string $identifier): ?ScopeEntityInterface
    {
        $allowed = [
            'mail.read', 'folders.read', 'mail.write', 'mail.send',
            'folders.write', 'contacts.read', 'contacts.write',
        ];
        if (!in_array($identifier, $allowed, true)) {
            return null;
        }

        $scope = new ScopeEntity();
        $scope->setIdentifier($identifier);

        return $scope;
    }

    /**
     * @param ScopeEntityInterface[] $scopes
     * @return ScopeEntityInterface[]
     */
    public function finalizeScopes(
        array $scopes,
        string $grantType,
        ClientEntityInterface $client,
        ?string $userIdentifier = null,
        ?string $authCodeId = null
    ): array {
        unset($client);
        if (
            $grantType === ''
            || ($userIdentifier !== null && $userIdentifier === '')
            || ($authCodeId !== null && $authCodeId === '')
        ) {
            return [];
        }

        $known = GrantPolicy::knownScopes();

        return array_values(array_filter(
            $scopes,
            static fn (ScopeEntityInterface $scope): bool => in_array($scope->getIdentifier(), $known, true)
        ));
    }

    // ---- users ----

    public function getUserEntityByUserCredentials(
        string $username,
        string $password,
        string $grantType,
        ClientEntityInterface $client
    ): null {
        // Password grant is not supported; native Roundcube login is used.
        unset($username, $password, $grantType, $client);
        return null;
    }

    // ---- access tokens ----

    /**
     * @param ScopeEntityInterface[] $scopes
     */
    public function getNewToken(
        ClientEntityInterface $client,
        array $scopes,
        ?string $userIdentifier = null
    ): AccessTokenEntityInterface {
        $token = new AccessTokenEntity();
        $token->setClient($client);
        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }
        if (is_string($userIdentifier) && $userIdentifier !== '') {
            $token->setUserIdentifier($userIdentifier);
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessToken): void
    {
        $db = $this->db();
        $scopes = implode(
            ' ',
            array_map(
                static fn (ScopeEntityInterface $s): string => $s->getIdentifier(),
                $accessToken->getScopes()
            )
        );
        $db->query(
            self::INSERT
            . $db->table_name('roundcube_mcp_access_tokens') .
            ' (token_id, client_id, user_id, scopes, expires_at, revoked) VALUES (?, ?, ?, ?, ?, 0)',
            $accessToken->getIdentifier(),
            $accessToken->getClient()->getIdentifier(),
            $accessToken->getUserIdentifier(),
            $scopes,
            $accessToken->getExpiryDateTime()->format(self::TIMESTAMP_FORMAT)
        );
    }

    public function revokeAccessToken(string $tokenId): void
    {
        $db = $this->db();
        $db->query(
            self::UPDATE . $db->table_name('roundcube_mcp_access_tokens') . ' SET revoked = 1 WHERE token_id = ?',
            $tokenId
        );
    }

    /**
     * Revoke an access token only when owned by the given client.
     * Returns false on database failure so the caller fails closed.
     */
    public function revokeAccessTokenForClient(string $tokenId, string $clientId): bool
    {
        $db = $this->db();

        return $db->query(
            self::UPDATE . $db->table_name('roundcube_mcp_access_tokens')
            . ' SET revoked = 1 WHERE token_id = ? AND client_id = ?',
            $tokenId,
            $clientId
        ) !== false;
    }

    public function revokeRefreshTokensForAccessToken(string $accessTokenId): bool
    {
        $db = $this->db();

        return $db->query(
            self::UPDATE . $db->table_name('roundcube_mcp_refresh_tokens')
            . ' SET revoked = 1 WHERE access_token_id = ?',
            $accessTokenId
        ) !== false;
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        $db = $this->db();
        $result = $db->query(
            self::SELECT_REVOKED . $db->table_name('roundcube_mcp_access_tokens') . self::WHERE_TOKEN,
            $tokenId
        );

        $row = $result ? $db->fetch_assoc($result) : null;

        return !is_array($row) || (int) ($row['revoked'] ?? 1) === 1;
    }

    public function getAccessTokenEntity(string $tokenId): ?AccessTokenEntityInterface
    {
        $db = $this->db();
        $result = $db->query(
            'SELECT token_id, client_id, user_id, scopes, expires_at, revoked FROM '
            . $db->table_name('roundcube_mcp_access_tokens') .
            self::WHERE_TOKEN,
            $tokenId
        );

        $row = $result ? $db->fetch_assoc($result) : null;
        $client = is_array($row) ? $this->getClientEntity((string) $row['client_id']) : null;
        $tokenId = is_array($row) ? (string) $row['token_id'] : '';
        $userId = is_array($row) ? (string) ($row['user_id'] ?? '') : '';

        if (!is_array($row) || $client === null || $tokenId === '' || $userId === '') {
            return null;
        }

        $token = new AccessTokenEntity();
        $token->setIdentifier($tokenId);
        $token->setClient($client);
        $token->setUserIdentifier($userId);
        $token->setExpiryDateTime(new DateTimeImmutable((string) $row['expires_at']));
        foreach (explode(' ', (string) ($row['scopes'] ?? '')) as $scopeId) {
            if ($scopeId !== '') {
                $scope = $this->getScopeEntityByIdentifier($scopeId);
                if ($scope instanceof ScopeEntityInterface) {
                    $token->addScope($scope);
                }
            }
        }

        return $token;
    }

    // ---- auth codes ----

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCode): void
    {
        $db = $this->db();
        $scopes = implode(
            ' ',
            array_map(
                static fn (ScopeEntityInterface $s): string => $s->getIdentifier(),
                $authCode->getScopes()
            )
        );
        $db->query(
            self::INSERT
            . $db->table_name('roundcube_mcp_auth_codes') .
            ' (code_id, client_id, user_id, redirect_uri, scopes, expires_at, '
            . 'code_challenge, code_challenge_method, revoked) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)',
            $authCode->getIdentifier(),
            $authCode->getClient()->getIdentifier(),
            $authCode->getUserIdentifier(),
            $authCode->getRedirectUri(),
            $scopes,
            $authCode->getExpiryDateTime()->format(self::TIMESTAMP_FORMAT),
            null,
            null
        );
    }

    public function revokeAuthCode(string $codeId): void
    {
        $db = $this->db();
        $db->query(
            self::UPDATE . $db->table_name('roundcube_mcp_auth_codes') . ' SET revoked = 1 WHERE code_id = ?',
            $codeId
        );
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        $db = $this->db();
        $result = $db->query(
            self::SELECT_REVOKED . $db->table_name('roundcube_mcp_auth_codes') . ' WHERE code_id = ?',
            $codeId
        );

        if (!$result) {
            return true;
        }

        $row = $db->fetch_assoc($result);
        if (!is_array($row)) {
            return true;
        }

        return (int) ($row['revoked'] ?? 1) === 1;
    }

    public function getAuthCodeEntity(string $codeId): ?AuthCodeEntityInterface
    {
        $db = $this->db();
        $result = $db->query(
            'SELECT code_id, client_id, user_id, redirect_uri, scopes, expires_at, revoked FROM '
            . $db->table_name('roundcube_mcp_auth_codes') .
            ' WHERE code_id = ?',
            $codeId
        );

        $row = $result ? $db->fetch_assoc($result) : null;
        $client = is_array($row) ? $this->getClientEntity((string) $row['client_id']) : null;
        $codeId = is_array($row) ? (string) $row['code_id'] : '';
        $userId = is_array($row) ? (string) ($row['user_id'] ?? '') : '';
        $redirectUri = is_array($row) ? (string) $row['redirect_uri'] : '';

        if (
            !is_array($row) || (int) ($row['revoked'] ?? 1) === 1
            || $client === null || $codeId === '' || $userId === '' || $redirectUri === ''
        ) {
            return null;
        }

        $code = new AuthCodeEntity();
        $code->setIdentifier($codeId);
        $code->setClient($client);
        $code->setUserIdentifier($userId);
        $code->setRedirectUri($redirectUri);
        $code->setExpiryDateTime(new DateTimeImmutable((string) $row['expires_at']));
        foreach (explode(' ', (string) ($row['scopes'] ?? '')) as $scopeId) {
            if ($scopeId !== '') {
                $scope = $this->getScopeEntityByIdentifier($scopeId);
                if ($scope instanceof ScopeEntityInterface) {
                    $code->addScope($scope);
                }
            }
        }

        return $code;
    }

    // ---- refresh tokens ----

    public function getNewRefreshToken(): RefreshTokenEntityInterface
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshToken): void
    {
        $db = $this->db();
        $db->query(
            self::INSERT
            . $db->table_name('roundcube_mcp_refresh_tokens') .
            ' (token_id, access_token_id, client_id, user_id, expires_at, revoked) VALUES (?, ?, ?, ?, ?, 0)',
            $refreshToken->getIdentifier(),
            $refreshToken->getAccessToken()->getIdentifier(),
            $refreshToken->getAccessToken()->getClient()->getIdentifier(),
            $refreshToken->getAccessToken()->getUserIdentifier(),
            $refreshToken->getExpiryDateTime()->format(self::TIMESTAMP_FORMAT)
        );
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        $db = $this->db();
        $db->query(
            self::UPDATE . $db->table_name('roundcube_mcp_refresh_tokens') . ' SET revoked = 1 WHERE token_id = ?',
            $tokenId
        );
    }

    /**
     * Revoke a refresh token only when owned by the given client.
     * Returns false on database failure so the caller fails closed.
     */
    public function revokeRefreshTokenForClient(string $tokenId, string $clientId): bool
    {
        $db = $this->db();

        return $db->query(
            self::UPDATE . $db->table_name('roundcube_mcp_refresh_tokens')
            . ' SET revoked = 1 WHERE token_id = ? AND client_id = ?',
            $tokenId,
            $clientId
        ) !== false;
    }

    /**
     * @return array{client_id: string, access_token_id: string}|null
     */
    public function getRefreshTokenRecord(string $tokenId): ?array
    {
        $db = $this->db();
        $result = $db->query(
            'SELECT client_id, access_token_id FROM '
            . $db->table_name('roundcube_mcp_refresh_tokens') . self::WHERE_TOKEN,
            $tokenId
        );
        $row = $result ? $db->fetch_assoc($result) : null;
        if (!is_array($row)) {
            return null;
        }

        $clientId = (string) ($row['client_id'] ?? '');
        $accessTokenId = (string) ($row['access_token_id'] ?? '');

        return $clientId === '' || $accessTokenId === ''
            ? null
            : ['client_id' => $clientId, 'access_token_id' => $accessTokenId];
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        $db = $this->db();
        $result = $db->query(
            self::SELECT_REVOKED . $db->table_name('roundcube_mcp_refresh_tokens') . self::WHERE_TOKEN,
            $tokenId
        );

        if (!$result) {
            return true;
        }

        $row = $db->fetch_assoc($result);
        if (!is_array($row)) {
            return true;
        }

        return (int) ($row['revoked'] ?? 1) === 1;
    }

    // ---- grants ----

    /**
     * @param string[] $scopes
     */
    public function createGrant(
        string $userId,
        string $clientId,
        array $scopes,
        ?string $allowedFolders = null,
        ?string $hiddenFolders = null
    ): void {
        $db = $this->db();
        $existing = $db->query(
            'SELECT id FROM ' . $db->table_name('roundcube_mcp_grants') . self::WHERE_USER_CLIENT,
            $userId,
            $clientId
        );
        $row = $existing ? $db->fetch_assoc($existing) : null;

        if (is_array($row)) {
            $db->query(
                self::UPDATE
                . $db->table_name('roundcube_mcp_grants') .
                ' SET scopes = ?, allowed_folders = ?, hidden_folders = ?, '
                . 'enabled = 1' . self::WHERE_USER_CLIENT,
                implode(' ', $scopes),
                $allowedFolders,
                $hiddenFolders,
                $userId,
                $clientId
            );
        } else {
            $db->query(
                self::INSERT
                . $db->table_name('roundcube_mcp_grants') .
                ' (user_id, client_id, scopes, allowed_folders, hidden_folders, '
                . 'enabled, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)',
                $userId,
                $clientId,
                implode(' ', $scopes),
                $allowedFolders,
                $hiddenFolders,
                date(self::TIMESTAMP_FORMAT)
            );
        }
    }

    /**
     * Connected grants for a single user.
     *
     * @return list<array<string, string>>
     */
    public function getGrants(string $userId): array
    {
        if ($userId === '') {
            return [];
        }

        $db = $this->db();
        $result = $db->query(
            'SELECT client_id, scopes, allowed_folders, hidden_folders, enabled, created_at, last_used_at FROM '
            . $db->table_name('roundcube_mcp_grants') . self::WHERE_USER,
            $userId
        );

        if (!$result) {
            return [];
        }

        $rows = [];
        while ($row = $db->fetch_assoc($result)) {
            $rows[] = [
                'client_id' => (string) ($row['client_id'] ?? ''),
                'scopes' => (string) ($row['scopes'] ?? ''),
                'allowed_folders' => (string) ($row['allowed_folders'] ?? ''),
                'hidden_folders' => (string) ($row['hidden_folders'] ?? ''),
                'enabled' => (string) ($row['enabled'] ?? '0'),
                'created_at' => (string) ($row['created_at'] ?? ''),
                'last_used_at' => (string) ($row['last_used_at'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Count recent activity rows for a user, action and outcome.
     */
    public function countRecentActions(string $userId, string $action, string $outcome, int $sinceTimestamp): int
    {
        if ($userId === '') {
            return PHP_INT_MAX;
        }

        $db = $this->db();
        $result = $db->query(
            'SELECT COUNT(*) AS c FROM ' . $db->table_name('roundcube_mcp_activity')
            . ' WHERE user_id = ? AND action = ? AND outcome = ? AND created_at >= ?',
            $userId,
            $action,
            $outcome,
            date(self::TIMESTAMP_FORMAT, $sinceTimestamp)
        );

        if (!$result) {
            return PHP_INT_MAX;
        }

        $row = $db->fetch_assoc($result);

        return is_array($row) ? (int) ($row['c'] ?? PHP_INT_MAX) : PHP_INT_MAX;
    }

    /**
     * Revoke one client (or all clients) for a user: delete grants and revoke
     * access and refresh tokens immediately.
     */
    public function revokeAccess(string $userId, ?string $clientId = null): void
    {
        if ($userId === '') {
            return;
        }

        $db = $this->db();

        if ($clientId === null) {
            $db->query(
                self::UPDATE . $db->table_name('roundcube_mcp_access_tokens')
                . self::REVOKE_FOR_USER,
                $userId
            );
            $db->query(
                self::UPDATE . $db->table_name('roundcube_mcp_refresh_tokens')
                . self::REVOKE_FOR_USER,
                $userId
            );
            $db->query(
                self::UPDATE . $db->table_name('roundcube_mcp_auth_codes')
                . self::REVOKE_FOR_USER,
                $userId
            );
            $db->query(
                self::DELETE . $db->table_name('roundcube_mcp_grants') . self::WHERE_USER,
                $userId
            );
            $db->query(
                self::DELETE . $db->table_name('roundcube_mcp_client_backends') . self::WHERE_USER,
                $userId
            );
        } else {
            $db->query(
                self::UPDATE . $db->table_name('roundcube_mcp_access_tokens')
                . self::REVOKE_FOR_USER_CLIENT,
                $userId,
                $clientId
            );
            $db->query(
                self::UPDATE . $db->table_name('roundcube_mcp_refresh_tokens')
                . self::REVOKE_FOR_USER_CLIENT,
                $userId,
                $clientId
            );
            $db->query(
                self::UPDATE . $db->table_name('roundcube_mcp_auth_codes')
                . self::REVOKE_FOR_USER_CLIENT,
                $userId,
                $clientId
            );
            $db->query(
                self::DELETE . $db->table_name('roundcube_mcp_grants') . self::WHERE_USER_CLIENT,
                $userId,
                $clientId
            );
            $db->query(
                self::DELETE . $db->table_name('roundcube_mcp_client_backends') . self::WHERE_USER_CLIENT,
                $userId,
                $clientId
            );
        }
    }
}
