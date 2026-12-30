<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use DateTimeImmutable;
use DateTimeZone;
use Defuse\Crypto\Crypto;
use Defuse\Crypto\Exception\BadFormatException;
use Defuse\Crypto\Exception\EnvironmentIsBrokenException;
use Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException;
use Defuse\Crypto\Key;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Exception as JwtException;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\UnencryptedToken;
use Lcobucci\JWT\Validation\Constraint\LooseValidAt;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\RequiredConstraintsViolated;
use Psr\Clock\ClockInterface;
use RoundcubeMcp\Config;
use RoundcubeMcp\Exception\PluginException;
use RoundcubeMcp\Storage\Repository;

/**
 * Token-specific revocation logic for the Revocation endpoint.
 */
final class RevocationTokens
{
    public function __construct(
        private readonly Repository $repository,
        private readonly Config $config,
    ) {
    }

    public function revokeToken(string $token, string $clientId, ?string $hint): string
    {
        $keys = $this->loadKeys();
        if ($keys === null) {
            return 'unavailable';
        }
        [$publicKeyContents, $encryptionKey] = $keys;

        $attempts = $hint === 'refresh_token' ? ['refresh', 'access'] : ['access', 'refresh'];
        foreach ($attempts as $type) {
            $outcome = $type === 'access'
                ? $this->revokeAccessToken($token, $clientId, $publicKeyContents)
                : $this->revokeRefreshToken($token, $clientId, $encryptionKey);

            if ($outcome === 'foreign' || $outcome === 'unavailable' || $outcome === 'revoked') {
                return $outcome;
            }
        }

        return 'invalid';
    }

    /**
     * @return array{0: non-empty-string, 1: Key}|null
     */
    private function loadKeys(): ?array
    {
        try {
            return [$this->publicKeyContents(), $this->encryptionKey()];
        } catch (PluginException) {
            return null;
        }
    }

    /**
     * @return 'revoked'|'invalid'|'foreign'|'unavailable'
     */
    /**
     * @param non-empty-string $publicKeyContents
     */
    /**
     * @param non-empty-string $publicKeyContents
     */
    private function revokeAccessToken(
        string $token,
        string $clientId,
        string $publicKeyContents
    ): string {
        $jwt = $this->parseAccessTokenJwt($token, $publicKeyContents);
        if ($jwt === null) {
            return 'invalid';
        }

        return $this->revokeValidatedAccessToken($jwt, $clientId);
    }

    /**
     * @param non-empty-string $publicKeyContents
     */
    private function parseAccessTokenJwt(string $token, string $publicKeyContents): ?UnencryptedToken
    {
        if ($token === '' || substr_count($token, '.') !== 2) {
            return null;
        }

        try {
            $configuration = Configuration::forAsymmetricSigner(
                new Sha256(),
                InMemory::plainText('empty', 'empty'),
                InMemory::plainText($publicKeyContents)
            )->withValidationConstraints(
                new SignedWith(new Sha256(), InMemory::plainText($publicKeyContents)),
                new LooseValidAt(new class () implements ClockInterface {
                    public function now(): DateTimeImmutable
                    {
                        return new DateTimeImmutable('now', new DateTimeZone(date_default_timezone_get()));
                    }
                })
            );
            $jwt = $configuration->parser()->parse($token);
            $configuration->validator()->assert($jwt, ...$configuration->validationConstraints());
        } catch (JwtException | RequiredConstraintsViolated) {
            return null;
        }

        return $jwt instanceof UnencryptedToken ? $jwt : null;
    }

    /**
     * @return 'revoked'|'foreign'|'unavailable'
     */
    private function revokeValidatedAccessToken(UnencryptedToken $jwt, string $clientId): string
    {
        $jti = $jwt->claims()->get('jti');
        if (!is_string($jti) || $jti === '' || !in_array($clientId, $this->audiences($jwt), true)) {
            return 'foreign';
        }

        $entity = $this->repository->getAccessTokenEntity($jti);
        if ($entity !== null && $entity->getClient()->getIdentifier() !== $clientId) {
            return 'foreign';
        }

        $revoked = $this->repository->revokeAccessTokenForClient($jti, $clientId)
            && $this->repository->revokeRefreshTokensForAccessToken($jti);

        return $revoked ? 'revoked' : 'unavailable';
    }

    /**
     * @return list<string>
     */
    private function audiences(UnencryptedToken $jwt): array
    {
        $aud = $jwt->claims()->get('aud');
        if (is_string($aud)) {
            return [$aud];
        }
        if (!is_array($aud)) {
            return [];
        }

        return array_values(array_filter(array_map('strval', $aud), 'is_string'));
    }

    /**
     * @return 'revoked'|'invalid'|'foreign'|'unavailable'
     */
    private function revokeRefreshToken(string $token, string $clientId, Key $encryptionKey): string
    {
        $payload = $this->decryptRefreshPayload($token, $encryptionKey);
        if ($payload === null) {
            return 'invalid';
        }

        return $this->revokeValidatedRefreshToken($payload, $clientId);
    }

    /**
     * @return array{client_id: string, refresh_token_id: string, access_token_id: string}|null
     */
    private function decryptRefreshPayload(string $token, Key $encryptionKey): ?array
    {
        $payload = $this->decryptAndDecode($token, $encryptionKey);
        if ($payload === null) {
            return null;
        }

        $clientId = $payload['client_id'] ?? null;
        $refreshId = $payload['refresh_token_id'] ?? null;
        $accessId = $payload['access_token_id'] ?? null;
        if (
            !is_string($clientId) || $clientId === '' || !is_string($refreshId) || $refreshId === ''
            || !is_string($accessId) || $accessId === ''
        ) {
            return null;
        }

        return ['client_id' => $clientId, 'refresh_token_id' => $refreshId, 'access_token_id' => $accessId];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decryptAndDecode(string $token, Key $encryptionKey): ?array
    {
        try {
            $plain = Crypto::decrypt($token, $encryptionKey);
        } catch (WrongKeyOrModifiedCiphertextException | EnvironmentIsBrokenException) {
            return null;
        }

        $payload = json_decode($plain, true);

        return is_array($payload) ? $payload : null;
    }

    /**
     * @param array{client_id: string, refresh_token_id: string, access_token_id: string} $payload
     * @return 'revoked'|'invalid'|'foreign'|'unavailable'
     */
    private function revokeValidatedRefreshToken(array $payload, string $clientId): string
    {
        $record = $this->repository->getRefreshTokenRecord($payload['refresh_token_id']);
        if ($record === null || $record['access_token_id'] !== $payload['access_token_id']) {
            return 'invalid';
        }
        if ($payload['client_id'] !== $clientId || $record['client_id'] !== $clientId) {
            return 'foreign';
        }

        $revoked = $this->repository->revokeRefreshTokenForClient($payload['refresh_token_id'], $clientId)
            && $this->repository->revokeAccessTokenForClient($payload['access_token_id'], $clientId);

        return $revoked ? 'revoked' : 'unavailable';
    }

    /**
     * @return non-empty-string
     */
    private function publicKeyContents(): string
    {
        $dir = $this->config->oauthKeyDir();
        foreach (['public.key', 'private.key'] as $name) {
            $file = $dir !== '' ? $dir . '/' . $name : '';
            if ($file === '' || !is_file($file) || !is_readable($file)) {
                continue;
            }
            $contents = file_get_contents($file);
            if (is_string($contents) && $contents !== '') {
                return $contents;
            }
        }

        throw new PluginException('OAuth public key is not configured (roundcube_mcp_oauth_key_dir).');
    }

    private function encryptionKey(): Key
    {
        $dir = $this->config->oauthKeyDir();
        $file = $dir !== '' ? $dir . '/encryption.key' : '';
        if ($file !== '' && is_file($file) && is_readable($file)) {
            return $this->loadEncryptionKey(trim((string) file_get_contents($file)));
        }

        $env = getenv('ROUNDCUBE_MCP_OAUTH_ENC_KEY');

        return $this->loadEncryptionKey(is_string($env) ? $env : '');
    }

    private function loadEncryptionKey(string $value): Key
    {
        if ($value === '') {
            throw new PluginException('OAuth encryption key is not configured.');
        }

        try {
            return Key::loadFromAsciiSafeString($value);
        } catch (BadFormatException | EnvironmentIsBrokenException $e) {
            throw new PluginException('OAuth encryption key is invalid.', 0, $e);
        }
    }
}
