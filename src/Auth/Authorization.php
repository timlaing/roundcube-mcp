<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\ResourceServer;
use RoundcubeMcp\Auth\ClientIdMetadata;
use RoundcubeMcp\Auth\DiscoveryMetadata;
use RoundcubeMcp\Auth\ResourceAuthCodeGrant;
use RoundcubeMcp\Auth\ResourceBearerTokenResponse;
use RoundcubeMcp\Auth\ResourceBearerTokenValidator;
use RoundcubeMcp\Auth\ResourceRefreshTokenGrant;
use RoundcubeMcp\Auth\FileCimdCache;
use RoundcubeMcp\Auth\HttpCimdFetcher;
use RoundcubeMcp\Auth\Repositories\AccessTokenRepository;
use RoundcubeMcp\Auth\Repositories\AuthCodeRepository;
use RoundcubeMcp\Auth\Repositories\ClientRepository;
use RoundcubeMcp\Auth\Repositories\RefreshTokenRepository;
use RoundcubeMcp\Auth\Repositories\ScopeRepository;
use RoundcubeMcp\Auth\Repositories\UserRepository;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Exception\PluginException;

/**
 * Wires the maintained OAuth 2.0 authorization server (League) and the
 * resource server used to validate bearer tokens on MCP requests.
 */
final class Authorization
{
    /** Grant identifiers enabled on the authorization server (RFC 8414). */
    public const SUPPORTED_GRANT_TYPES = ['authorization_code', 'refresh_token'];

    public function __construct(
        private readonly Repository $repository,
        private readonly Config $config,
        private readonly ?CimdFetcher $cimdFetcher = null,
    ) {
    }

    public function authorizationServer(): AuthorizationServer
    {
        $clientRepository = new ClientRepository($this->repository, $this->clientIdMetadata());
        $scopeRepository = new ScopeRepository($this->repository);
        $accessTokenRepository = new AccessTokenRepository($this->repository);
        $authCodeRepository = new AuthCodeRepository($this->repository);
        $refreshTokenRepository = new RefreshTokenRepository($this->repository);

        $privateKey = $this->privateKey();

        $resource = (new DiscoveryMetadata($this->config))->resource();

        $server = new AuthorizationServer(
            $clientRepository,
            $accessTokenRepository,
            $scopeRepository,
            $privateKey,
            $this->encryptionKey(),
            new ResourceBearerTokenResponse()
        );

        // Rotation is mandatory: redeeming a refresh token revokes both the
        // presented refresh token and its associated access token.
        $server->revokeRefreshTokens(true);

        $accessTokenTTL = new \DateInterval('PT' . $this->config->accessTokenTtl() . 'S');
        $refreshTokenTTL = new \DateInterval('PT' . $this->config->refreshTokenTtl() . 'S');

        $authCodeGrant = new ResourceAuthCodeGrant(
            $authCodeRepository,
            $refreshTokenRepository,
            new \DateInterval('PT' . $this->config->authorizationCodeTtl() . 'S')
        );
        $authCodeGrant->setResource($resource);
        $authCodeGrant->setRefreshTokenTTL($refreshTokenTTL);
        $server->enableGrantType($authCodeGrant, $accessTokenTTL);

        $refreshTokenGrant = new ResourceRefreshTokenGrant($refreshTokenRepository);
        $refreshTokenGrant->setResource($resource);
        $refreshTokenGrant->setRefreshTokenTTL($refreshTokenTTL);
        $server->enableGrantType($refreshTokenGrant, $accessTokenTTL);

        return $server;
    }

    public function resourceServer(): ResourceServer
    {
        $accessTokenRepository = new AccessTokenRepository($this->repository);
        $resource = (new DiscoveryMetadata($this->config))->resource();

        return new ResourceServer(
            $accessTokenRepository,
            $this->publicKey(),
            new ResourceBearerTokenValidator(
                $accessTokenRepository,
                $this->publicKey(),
                $resource
            )
        );
    }

    private function clientIdMetadata(): ClientIdMetadata
    {
        // The key directory is read-only for the web server in documented installs.
        $cacheDir = sys_get_temp_dir() . '/roundcube-mcp-cimd-'
            . substr(hash('sha256', $this->config->oauthKeyDir() . "\0" . $this->config->publicBaseUrl()), 0, 16);

        return new ClientIdMetadata(
            $this->config,
            $this->cimdFetcher ?? new HttpCimdFetcher(),
            new FileCimdCache($cacheDir)
        );
    }

    private function privateKey(): CryptKey
    {
        $dir = $this->config->oauthKeyDir();
        $file = $dir !== '' ? $dir . '/private.key' : '';

        if ($file !== '' && is_file($file) && is_readable($file)) {
            return new CryptKey($file);
        }

        throw new PluginException('OAuth private key is not configured (roundcube_mcp_oauth_key_dir).');
    }

    private function publicKey(): CryptKey
    {
        $dir = $this->config->oauthKeyDir();
        $file = $dir !== '' ? $dir . '/public.key' : '';

        if ($file !== '' && is_file($file) && is_readable($file)) {
            return new CryptKey($file, null, false);
        }

        // Fall back to deriving from private key if present.
        $private = $dir !== '' ? $dir . '/private.key' : '';
        if ($private !== '' && is_file($private) && is_readable($private)) {
            return new CryptKey($private, null, false);
        }

        throw new PluginException('OAuth public key is not configured (roundcube_mcp_oauth_key_dir).');
    }

    private function encryptionKey(): \Defuse\Crypto\Key
    {
        $dir = $this->config->oauthKeyDir();
        $file = $dir !== '' ? $dir . '/encryption.key' : '';

        if ($file !== '' && is_file($file) && is_readable($file)) {
            $contents = (string) file_get_contents($file);

            return \Defuse\Crypto\Key::loadFromAsciiSafeString(trim($contents));
        }

        $env = getenv('ROUNDCUBE_MCP_OAUTH_ENC_KEY');
        if (is_string($env) && $env !== '') {
            return \Defuse\Crypto\Key::loadFromAsciiSafeString($env);
        }

        throw new PluginException(
            'OAuth encryption key is not configured '
            . '(roundcube_mcp_oauth_key_dir/encryption.key or ROUNDCUBE_MCP_OAUTH_ENC_KEY).'
        );
    }
}
