<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Auth\Repositories\AccessTokenRepository;
use RoundcubeMcp\Auth\Repositories\ClientRepository;
use RoundcubeMcp\Auth\Repositories\RefreshTokenRepository;
use RoundcubeMcp\Auth\Repositories\ScopeRepository;
use RoundcubeMcp\Auth\Revocation;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeCimdFetcher;
use RoundcubeMcp\Tests\Support\FakeDbState;


final class RevocationTest extends TestCase
{
    private string $dir;
    private Repository $repository;
    private Config $config;
    private Authorization $authorization;
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        \rcube_db::$state = new FakeDbState();
        $this->dir = sys_get_temp_dir() . '/rcmcp-revoke-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        file_put_contents($this->dir . '/private.key', $private);
        file_put_contents($this->dir . '/public.key', $details['key']);
        file_put_contents($this->dir . '/encryption.key', \Defuse\Crypto\Key::createNewRandomKey()->saveToAsciiSafeString());
        chmod($this->dir . '/private.key', 0600);
        chmod($this->dir . '/public.key', 0600);
        chmod($this->dir . '/encryption.key', 0600);

        $this->repository = new Repository(static fn (): \rcube_db => new \rcube_db());
        $this->config = Config::fromArray(['roundcube_mcp_oauth_key_dir' => $this->dir, 'roundcube_mcp_allow_cimd' => false]);
        $this->authorization = new Authorization($this->repository, $this->config);
        $this->factory = new Psr17Factory();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        $cacheDir = sys_get_temp_dir() . '/roundcube-mcp-cimd-'
            . substr(hash('sha256', $this->dir . "\0" . ''), 0, 16);
        foreach (glob($cacheDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($cacheDir);
    }

    /**
     * Guards the root cause of the pre-fix failure: passing a raw token string
     * to the repository identifier methods never revoked the stored row.
     */
    public function testPresentedTokenStringsAreNotStoredIdentifiers(): void
    {
        ['access_token' => $jwt, 'refresh_token' => $refresh] = $this->issueTokens('codex', 'codex-secret');
        $claims = $this->jwtClaims($jwt);

        self::assertTrue($this->repository->isAccessTokenRevoked($jwt));
        // Unknown token ids fail closed as revoked on the repository lookup.
        self::assertTrue($this->repository->isRefreshTokenRevoked($refresh));
        self::assertNotSame($jwt, $claims['jti']);
    }

    public function testRevokeAccessTokenBlocksResourceServerAndRefreshRedemption(): void
    {
        ['access_token' => $jwt, 'refresh_token' => $refresh] = $this->issueTokens('codex', 'codex-secret');
        $claims = $this->jwtClaims($jwt);

        $response = $this->service()->handle(
            $this->basicRevocationRequest($jwt, 'codex', 'codex-secret', 'access_token')
        );
        $this->assertSuccessResponse($response);

        self::assertTrue($this->repository->isAccessTokenRevoked($claims['jti']));
        $this->expectResourceServerRejection($jwt);
        $this->expectRefreshRedemptionFailure($refresh, 'codex', 'codex-secret');
    }

    public function testRevokeRefreshTokenBlocksRedemptionAndLinkedAccessToken(): void
    {
        ['access_token' => $jwt, 'refresh_token' => $refresh] = $this->issueTokens('codex', 'codex-secret');
        $claims = $this->jwtClaims($jwt);
        $refreshId = (string) $this->refreshPayload($refresh)['refresh_token_id'];

        $response = $this->service()->handle(
            $this->basicRevocationRequest($refresh, 'codex', 'codex-secret', 'refresh_token')
        );
        $this->assertSuccessResponse($response);

        self::assertTrue($this->repository->isRefreshTokenRevoked($refreshId));
        self::assertTrue($this->repository->isAccessTokenRevoked($claims['jti']));
        $this->expectRefreshRedemptionFailure($refresh, 'codex', 'codex-secret');
        $this->expectResourceServerRejection($jwt);
    }

    public function testRevocationWithoutHintAutoDetectsTokenType(): void
    {
        $first = $this->issueTokens('codex', 'codex-secret');
        $second = $this->issueTokens('codex', 'codex-secret');

        $this->assertSuccessResponse($this->service()->handle($this->revocationRequest([
            'token' => $first['access_token'],
            'client_id' => 'codex',
            'client_secret' => 'codex-secret',
        ])));
        $this->assertSuccessResponse($this->service()->handle($this->revocationRequest([
            'token' => $second['refresh_token'],
            'client_id' => 'codex',
            'client_secret' => 'codex-secret',
        ])));

        $this->expectResourceServerRejection($first['access_token']);
        $this->expectRefreshRedemptionFailure($second['refresh_token'], 'codex', 'codex-secret');
    }

    public function testRejectsInvalidClientCredentialsAndMixedAuthMethods(): void
    {
        ['access_token' => $jwt] = $this->issueTokens('codex', 'codex-secret');
        $service = $this->service();

        $missing = $service->handle($this->revocationRequest(['token' => $jwt]));
        self::assertSame(401, $missing->getStatusCode());
        self::assertSame('invalid_client', json_decode((string) $missing->getBody(), true)['error']);

        $wrong = $service->handle($this->basicRevocationRequest($jwt, 'codex', 'wrong'));
        self::assertSame(401, $wrong->getStatusCode());
        self::assertStringStartsWith('Basic ', $wrong->getHeaderLine('WWW-Authenticate'));

        $mixed = $service->handle($this->revocationRequest([
            'token' => $jwt,
            'client_secret' => 'codex-secret',
        ], 'Basic ' . base64_encode('codex:codex-secret')));
        self::assertSame(401, $mixed->getStatusCode());

        $mismatched = $service->handle($this->revocationRequest([
            'token' => $jwt,
            'client_id' => 'other',
        ], 'Basic ' . base64_encode('codex:codex-secret')));
        self::assertSame(401, $mismatched->getStatusCode());

        $bearer = $service->handle($this->revocationRequest(['token' => $jwt], 'Bearer ' . $jwt));
        self::assertSame(401, $bearer->getStatusCode());

        // Nothing was revoked.
        $this->expectResourceServerAccepts($jwt);
    }

    public function testBasicAuthViaServerParamsIsAccepted(): void
    {
        ['access_token' => $jwt] = $this->issueTokens('codex', 'codex-secret');
        $claims = $this->jwtClaims($jwt);

        // Emulate a SAPI that populates PHP_AUTH_* without HTTP_AUTHORIZATION.
        $request = $this->factory->createServerRequest(
            'POST',
            'https://mcp.example.test/mcp.php?route=revoke',
            ['PHP_AUTH_USER' => 'codex', 'PHP_AUTH_PW' => 'codex-secret']
        )->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->factory->createStream(http_build_query(['token' => $jwt])));

        $this->assertSuccessResponse($this->service()->handle($request));
        self::assertTrue($this->repository->isAccessTokenRevoked($claims['jti']));
    }

    public function testRefusesForeignValidTokensWithoutRevokingThem(): void
    {
        $this->issueTokens('codex', 'codex-secret');
        $foreign = $this->issueTokens('other-client', 'other-secret');
        $foreignClaims = $this->jwtClaims($foreign['access_token']);
        $foreignRefreshId = (string) $this->refreshPayload($foreign['refresh_token'])['refresh_token_id'];

        $service = $this->service();
        $accessResponse = $service->handle(
            $this->basicRevocationRequest($foreign['access_token'], 'codex', 'codex-secret')
        );
        self::assertSame(400, $accessResponse->getStatusCode());
        self::assertSame('invalid_grant', json_decode((string) $accessResponse->getBody(), true)['error']);

        $refreshResponse = $service->handle(
            $this->basicRevocationRequest($foreign['refresh_token'], 'codex', 'codex-secret', 'refresh_token')
        );
        self::assertSame(400, $refreshResponse->getStatusCode());
        self::assertSame('invalid_grant', json_decode((string) $refreshResponse->getBody(), true)['error']);

        self::assertFalse($this->repository->isAccessTokenRevoked($foreignClaims['jti']));
        self::assertFalse($this->repository->isRefreshTokenRevoked($foreignRefreshId));
        $this->expectResourceServerAccepts($foreign['access_token']);
        $this->expectRefreshRedemptionSucceeds($foreign['refresh_token'], 'other-client', 'other-secret');
    }

    public function testUnknownMalformedTamperedAndExpiredTokensReturnUniform200(): void
    {
        ['access_token' => $jwt] = $this->issueTokens('codex', 'codex-secret');
        $parts = explode('.', $jwt);
        $tampered = $parts[0] . '.' . $parts[1] . '.' . str_repeat('A', strlen($parts[2]));
        $expiredClaims = array_merge($this->jwtClaims($jwt), ['exp' => time() - 60]);
        $expired = $parts[0] . '.' . rtrim(strtr(base64_encode((string) json_encode($expiredClaims)), '+/', '-_'), '=')
            . '.' . $parts[2];
        $unknownRefresh = \Defuse\Crypto\Crypto::encrypt(
            (string) json_encode([
                'client_id' => 'codex',
                'refresh_token_id' => 'does-not-exist',
                'access_token_id' => 'does-not-exist',
                'expire_time' => time() + 3600,
            ]),
            \Defuse\Crypto\Key::loadFromAsciiSafeString(trim((string) file_get_contents($this->dir . '/encryption.key')))
        );

        $tokens = [
            'not-a-token',
            $tampered,
            $expired,
            'def50200notvalidciphertext',
            $unknownRefresh,
        ];
        $responses = [];
        foreach ($tokens as $token) {
            $responses[] = $this->service()->handle($this->basicRevocationRequest($token, 'codex', 'codex-secret', 'unknown_hint'));
        }
        $expected = $responses[0];
        foreach ($responses as $response) {
            self::assertSame(200, $response->getStatusCode());
            self::assertSame((string) $expected->getBody(), (string) $response->getBody());
            self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        }

        // Existing tokens are untouched.
        $this->expectResourceServerAccepts($jwt);
    }

    public function testMissingTokenReturns400InvalidRequest(): void
    {
        $this->repository->upsertClient(
            'codex',
            'Synthetic Client',
            'http://127.0.0.1/callback',
            true,
            password_hash('codex-secret', PASSWORD_DEFAULT)
        );
        $response = $this->service()->handle($this->basicRevocationRequest('', 'codex', 'codex-secret'));
        self::assertSame(400, $response->getStatusCode());
        self::assertSame('invalid_request', json_decode((string) $response->getBody(), true)['error']);
    }

    public function testPublicCimdClientCanRevokeOwnTokensOnlyWhenCimdEnabled(): void
    {
        $clientId = 'https://client.example.test/oauth/client.json';
        $fetcher = new FakeCimdFetcher();
        $fetcher->add($clientId, [
            'client_id' => $clientId,
            'client_name' => 'Synthetic CIMD Client',
            'redirect_uris' => ['http://127.0.0.1/callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]);
        $cimdConfig = Config::fromArray([
            'roundcube_mcp_oauth_key_dir' => $this->dir,
            'roundcube_mcp_allow_cimd' => true,
            'roundcube_mcp_cimd_cache_ttl' => 0,
        ]);
        $authorization = new Authorization($this->repository, $cimdConfig, $fetcher);
        $tokens = $this->issueTokens($clientId, null, $authorization, false);
        $claims = $this->jwtClaims($tokens['access_token']);

        $disabled = $this->service()->handle($this->revocationRequest([
            'token' => $tokens['access_token'],
            'client_id' => $clientId,
        ]));
        self::assertSame(401, $disabled->getStatusCode());

        $enabledService = new Revocation($this->repository, $cimdConfig);
        $this->assertSuccessResponse($enabledService->handle($this->revocationRequest([
            'token' => $tokens['access_token'],
            'client_id' => $clientId,
        ])));
        self::assertTrue($this->repository->isAccessTokenRevoked($claims['jti']));
        $this->expectResourceServerRejection($tokens['access_token']);
    }

    public function testMissingKeyConfigurationFailsClosedWith503(): void
    {
        ['access_token' => $jwt] = $this->issueTokens('codex', 'codex-secret');
        $service = new Revocation(
            $this->repository,
            Config::fromArray(['roundcube_mcp_oauth_key_dir' => ''])
        );
        $response = $service->handle($this->basicRevocationRequest($jwt, 'codex', 'codex-secret'));
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('temporarily_unavailable', json_decode((string) $response->getBody(), true)['error']);
        $this->expectResourceServerAccepts($jwt);
    }

    public function testDatabaseFailureFailsClosedWith503(): void
    {
        ['access_token' => $jwt] = $this->issueTokens('codex', 'codex-secret');
        $broken = new Repository(static fn (): \rcube_db => new class () extends \rcube_db {
            public function query(mixed ...$args): mixed
            {
                return str_starts_with((string) ($args[0] ?? ''), 'UPDATE ') ? false : parent::query(...$args);
            }
        });
        $response = (new Revocation($broken, $this->config))
            ->handle($this->basicRevocationRequest($jwt, 'codex', 'codex-secret'));
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('temporarily_unavailable', json_decode((string) $response->getBody(), true)['error']);
    }

    private function service(): Revocation
    {
        return new Revocation($this->repository, $this->config);
    }

    private function assertSuccessResponse(\Psr\Http\Message\ResponseInterface $response): void
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('no-cache', $response->getHeaderLine('Pragma'));
    }

    /**
     * @return array{access_token: string, refresh_token: string}
     */
    private function issueTokens(
        string $clientId,
        ?string $secret,
        ?Authorization $authorization = null,
        bool $registerClient = true
    ): array {
        if ($registerClient) {
            $this->repository->upsertClient(
                $clientId,
                'Synthetic Client',
                'http://127.0.0.1/callback',
                $secret !== null,
                $secret !== null ? password_hash($secret, PASSWORD_DEFAULT) : null
            );
        }

        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => 'http://127.0.0.1/callback',
            'scope' => 'mail.read',
            'state' => 'synthetic-state',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        $server = ($authorization ?? $this->authorization)->authorizationServer();
        $authRequest = $server->validateAuthorizationRequest(
            $this->factory->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=authorize&' . $query)
        );
        $user = new \RoundcubeMcp\Auth\Entities\User();
        $user->setIdentifier('1');
        $authRequest->setUser($user);
        $authRequest->setAuthorizationApproved(true);
        $authResponse = $server->completeAuthorizationRequest($authRequest, new Response());
        $location = (string) $authResponse->getHeaderLine('Location');
        parse_str((string) (parse_url($location, PHP_URL_QUERY) ?? ''), $locationParts);
        $code = (string) ($locationParts['code'] ?? '');
        self::assertNotSame('', $code);

        $tokenResponse = $server->respondToAccessTokenRequest(
            $this->factory->createServerRequest('POST', 'https://mcp.example.test/mcp.php?route=token')
                ->withParsedBody([
                    'grant_type' => 'authorization_code',
                    'client_id' => $clientId,
                    'client_secret' => $secret,
                    'redirect_uri' => 'http://127.0.0.1/callback',
                    'code' => $code,
                    'code_verifier' => $verifier,
                ]),
            new Response()
        );
        $tokens = json_decode((string) $tokenResponse->getBody(), true);
        self::assertIsArray($tokens);
        self::assertIsString($tokens['access_token'] ?? null);
        self::assertIsString($tokens['refresh_token'] ?? null);

        return ['access_token' => $tokens['access_token'], 'refresh_token' => $tokens['refresh_token']];
    }

    private function basicRevocationRequest(
        string $token,
        string $clientId,
        ?string $secret,
        ?string $hint = null
    ): \Psr\Http\Message\ServerRequestInterface {
        $fields = array_filter([
            'token' => $token,
            'token_type_hint' => $hint,
        ], static fn (mixed $v): bool => $v !== null);

        return $this->revocationRequest(
            $fields,
            'Basic ' . base64_encode($clientId . ':' . ($secret ?? ''))
        );
    }

    /**
     * @param array<string, string> $fields
     */
    private function revocationRequest(
        array $fields,
        ?string $authorization = null
    ): \Psr\Http\Message\ServerRequestInterface {
        $request = $this->factory->createServerRequest('POST', 'https://mcp.example.test/mcp.php?route=revoke')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->factory->createStream(http_build_query($fields)));
        if ($authorization !== null) {
            $request = $request->withHeader('Authorization', $authorization);
        }

        return $request;
    }

    /**
     * @return array<string, mixed>
     */
    private function jwtClaims(string $jwt): array
    {
        $parts = explode('.', $jwt);
        self::assertCount(3, $parts);
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        self::assertIsArray($claims);

        return $claims;
    }

    /**
     * @return array<string, mixed>
     */
    private function refreshPayload(string $refresh): array
    {
        $payload = json_decode(
            \Defuse\Crypto\Crypto::decrypt(
                $refresh,
                \Defuse\Crypto\Key::loadFromAsciiSafeString(trim((string) file_get_contents($this->dir . '/encryption.key')))
            ),
            true
        );
        self::assertIsArray($payload);

        return $payload;
    }

    private function expectResourceServerRejection(string $jwt): void
    {
        try {
            $this->authorization->resourceServer()->validateAuthenticatedRequest($this->bearerRequest($jwt));
            self::fail('Revoked access token was still accepted by the resource server.');
        } catch (OAuthServerException $e) {
            self::assertSame(401, $e->getHttpStatusCode());
        }
    }

    private function expectResourceServerAccepts(string $jwt): void
    {
        $validated = $this->authorization->resourceServer()->validateAuthenticatedRequest($this->bearerRequest($jwt));
        self::assertNotSame('', (string) $validated->getAttribute('oauth_access_token_id'));
    }

    private function bearerRequest(string $jwt): \Psr\Http\Message\ServerRequestInterface
    {
        return $this->factory->createServerRequest('POST', 'https://mcp.example.test/mcp.php?route=mcp')
            ->withHeader('Authorization', 'Bearer ' . $jwt);
    }

    private function expectRefreshRedemptionFailure(string $refresh, string $clientId, ?string $secret): void
    {
        try {
            $this->refreshServer()->respondToAccessTokenRequest(
                $this->refreshRequest($refresh, $clientId, $secret),
                new Response()
            );
            self::fail('Revoked refresh token was still redeemable.');
        } catch (OAuthServerException $e) {
            self::assertSame(400, $e->getHttpStatusCode());
            self::assertSame('invalid_grant', $e->getErrorType());
        }
    }

    private function expectRefreshRedemptionSucceeds(string $refresh, string $clientId, ?string $secret): void
    {
        $response = $this->refreshServer()->respondToAccessTokenRequest(
            $this->refreshRequest($refresh, $clientId, $secret),
            new Response()
        );
        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @param array<string, string> $params
     */
    private function refreshRequest(string $refresh, string $clientId, ?string $secret): \Psr\Http\Message\ServerRequestInterface
    {
        return $this->factory->createServerRequest('POST', 'https://mcp.example.test/mcp.php?route=token')
            ->withParsedBody([
                'grant_type' => 'refresh_token',
                'refresh_token' => $refresh,
                'client_id' => $clientId,
                'client_secret' => $secret,
            ]);
    }

    private function refreshServer(): AuthorizationServer
    {
        $server = new AuthorizationServer(
            new ClientRepository($this->repository),
            new AccessTokenRepository($this->repository),
            new ScopeRepository($this->repository),
            new \League\OAuth2\Server\CryptKey($this->dir . '/private.key'),
            \Defuse\Crypto\Key::loadFromAsciiSafeString(trim((string) file_get_contents($this->dir . '/encryption.key')))
        );
        $grant = new RefreshTokenGrant(new RefreshTokenRepository($this->repository));
        $grant->setRefreshTokenTTL(new \DateInterval('P30D'));
        $server->enableGrantType($grant, new \DateInterval('PT15M'));

        return $server;
    }
}
