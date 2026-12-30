<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use Defuse\Crypto\Crypto;
use Defuse\Crypto\Key;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Auth\DiscoveryMetadata;
use RoundcubeMcp\Auth\Entities\User;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeCimdFetcher;
use RoundcubeMcp\Tests\Support\FakeDbState;

/**
 * Synthetic end-to-end refresh-token flow through the real League OAuth server
 * and resource server, backed only by the in-memory Roundcube test double.
 */
final class RefreshTokenFlowTest extends TestCase
{
    private const CLIENT_ID = 'synthetic-client';
    private const OTHER_CLIENT_ID = 'synthetic-other-client';
    private const REDIRECT_URI = 'http://127.0.0.1/callback';
    private const USER_ID = '42';

    private FakeDbState $state;
    private Repository $repository;
    private string $dir;
    private Key $encryptionKey;
    private Psr17Factory $factory;

    protected function setUp(): void
    {
        $this->state = new FakeDbState();
        \rcube_db::$state = $this->state;
        $this->dir = sys_get_temp_dir() . '/rcmcp-refresh-' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0700, true);

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        file_put_contents($this->dir . '/private.key', $private);
        file_put_contents($this->dir . '/public.key', $details['key']);
        $this->encryptionKey = Key::createNewRandomKey();
        file_put_contents($this->dir . '/encryption.key', $this->encryptionKey->saveToAsciiSafeString());
        chmod($this->dir . '/private.key', 0600);
        chmod($this->dir . '/public.key', 0600);
        chmod($this->dir . '/encryption.key', 0600);

        $this->repository = new Repository(static fn (): \rcube_db => new \rcube_db());
        $this->factory = new Psr17Factory();
    }

    protected function tearDown(): void
    {
        @chmod($this->dir, 0700);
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

    public function testRefreshExchangeReturnsUsableCredentialsAndRotates(): void
    {
        $this->registerClient(self::CLIENT_ID);
        $this->registerClient(self::OTHER_CLIENT_ID);
        $issued = $this->issueTokens(self::CLIENT_ID, 'mail.read folders.read');

        $response = $this->refresh($issued['refresh_token'], self::CLIENT_ID);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $refreshed = $this->decode($response);

        self::assertNotSame($issued['access_token'], $refreshed['access_token']);
        self::assertNotSame($issued['refresh_token'], $refreshed['refresh_token']);
        self::assertSame($issued['expires_in'], $refreshed['expires_in']);

        // The refreshed access token is accepted by the protected resource.
        $validated = $this->service()->resourceServer()->validateAuthenticatedRequest(
            $this->factory->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=mcp')
                ->withHeader('Authorization', 'Bearer ' . $refreshed['access_token'])
        );
        self::assertSame(self::USER_ID, $validated->getAttribute('oauth_user_id'));
        self::assertSame(self::CLIENT_ID, $validated->getAttribute('oauth_client_id'));
        self::assertSame(['mail.read', 'folders.read'], $validated->getAttribute('oauth_scopes'));

        // Rotation revokes the old refresh token and the access token it issued.
        self::assertSame(
            'invalid_grant',
            $this->decode($this->refresh($issued['refresh_token'], self::CLIENT_ID))['error']
        );
        $this->expectException(OAuthServerException::class);
        $this->service()->resourceServer()->validateAuthenticatedRequest(
            $this->factory->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=mcp')
                ->withHeader('Authorization', 'Bearer ' . $issued['access_token'])
        );
    }

    public function testExpiredRefreshTokenIsRejected(): void
    {
        $this->registerClient(self::CLIENT_ID);
        $issued = $this->issueTokens(self::CLIENT_ID);
        $expired = $this->rewriteRefreshToken($issued['refresh_token'], static function (array $payload): array {
            $payload['expire_time'] = time() - 10;

            return $payload;
        });

        self::assertSame(
            'invalid_grant',
            $this->decode($this->refresh($expired, self::CLIENT_ID))['error']
        );
    }

    public function testRevokedRefreshTokenIsRejected(): void
    {
        $this->registerClient(self::CLIENT_ID);
        $issued = $this->issueTokens(self::CLIENT_ID);
        $payload = $this->readRefreshToken($issued['refresh_token']);
        $this->repository->revokeRefreshToken((string) $payload['refresh_token_id']);

        self::assertSame(
            'invalid_grant',
            $this->decode($this->refresh($issued['refresh_token'], self::CLIENT_ID))['error']
        );
    }

    public function testWrongClientIsRejected(): void
    {
        $this->registerClient(self::CLIENT_ID);
        $this->registerClient(self::OTHER_CLIENT_ID);
        $issued = $this->issueTokens(self::CLIENT_ID);

        self::assertSame(
            'invalid_grant',
            $this->decode($this->refresh($issued['refresh_token'], self::OTHER_CLIENT_ID))['error']
        );

        // The legitimate client can still redeem the token afterwards.
        self::assertSame(200, $this->refresh($issued['refresh_token'], self::CLIENT_ID)->getStatusCode());
    }

    public function testRefreshCannotEscalateOrWidenScopes(): void
    {
        $this->registerClient(self::CLIENT_ID);
        $issued = $this->issueTokens(self::CLIENT_ID, 'mail.read');

        self::assertSame(
            'invalid_scope',
            $this->decode($this->refresh($issued['refresh_token'], self::CLIENT_ID, 'mail.read mail.write'))['error']
        );
        self::assertSame(
            'invalid_scope',
            $this->decode($this->refresh($issued['refresh_token'], self::CLIENT_ID, 'folders.read'))['error']
        );

        // Narrowing to an already-granted subset is allowed and cannot widen later.
        $narrowedResponse = $this->refresh($issued['refresh_token'], self::CLIENT_ID, 'mail.read');
        self::assertSame(200, $narrowedResponse->getStatusCode());
        $narrowed = $this->decode($narrowedResponse);
        $validated = $this->service()->resourceServer()->validateAuthenticatedRequest(
            $this->factory->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=mcp')
                ->withHeader('Authorization', 'Bearer ' . $narrowed['access_token'])
        );
        self::assertSame(['mail.read'], $validated->getAttribute('oauth_scopes'));
        self::assertSame(
            'invalid_scope',
            $this->decode($this->refresh($narrowed['refresh_token'], self::CLIENT_ID, 'mail.read mail.write'))['error']
        );
    }

    public function testConfiguredLifetimesAreApplied(): void
    {
        $this->registerClient(self::CLIENT_ID);
        $service = new Authorization(
            $this->repository,
            Config::fromArray([
                'roundcube_mcp_oauth_key_dir' => $this->dir,
                'roundcube_mcp_access_token_ttl' => 120,
                'roundcube_mcp_refresh_token_ttl' => 600,
                'roundcube_mcp_authorization_code_ttl' => 60,
            ])
        );
        $issued = $this->issueTokens(self::CLIENT_ID, 'mail.read', $service);

        self::assertSame(120, $issued['expires_in']);
        $remaining = (int) $this->readRefreshToken($issued['refresh_token'])['expire_time'] - time();
        self::assertGreaterThan(590, $remaining);
        self::assertLessThanOrEqual(600, $remaining);

        $response = $this->tokenResponse([
            'grant_type' => 'refresh_token',
            'client_id' => self::CLIENT_ID,
            'refresh_token' => $issued['refresh_token'],
        ], $service);
        self::assertSame(200, $response->getStatusCode());
        $refreshed = $this->decode($response);
        self::assertSame(120, $refreshed['expires_in']);
        $refreshedRemaining = (int) $this->readRefreshToken($refreshed['refresh_token'])['expire_time'] - time();
        self::assertGreaterThan(590, $refreshedRemaining);
        self::assertLessThanOrEqual(600, $refreshedRemaining);
    }

    public function testCimdClientGrantRestrictionsArePreserved(): void
    {
        $fetcher = new FakeCimdFetcher();
        $codeOnlyId = 'https://client.example.test/code-only.json';
        $bothId = 'https://client.example.test/refresh-allowed.json';
        $fetcher->add($codeOnlyId, [
            'client_id' => $codeOnlyId,
            'client_name' => 'Code Only',
            'redirect_uris' => [self::REDIRECT_URI],
            'grant_types' => ['authorization_code'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]);
        $fetcher->add($bothId, [
            'client_id' => $bothId,
            'client_name' => 'Refresh Allowed',
            'redirect_uris' => [self::REDIRECT_URI],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]);
        $service = new Authorization(
            $this->repository,
            Config::fromArray([
                'roundcube_mcp_oauth_key_dir' => $this->dir,
                'roundcube_mcp_allow_cimd' => true,
            ]),
            $fetcher
        );

        $codeOnly = $this->issueTokens($codeOnlyId, 'mail.read', $service);
        self::assertArrayNotHasKey('refresh_token', $codeOnly);

        // A client whose CIMD omits refresh_token cannot redeem one either.
        $allowed = $this->issueTokens($bothId, 'mail.read', $service);
        $forgedForCodeOnly = $this->rewriteRefreshToken(
            (string) $allowed['refresh_token'],
            static function (array $payload) use ($codeOnlyId): array {
                $payload['client_id'] = $codeOnlyId;

                return $payload;
            }
        );
        self::assertSame(
            'unauthorized_client',
            $this->decode($this->tokenResponse([
                'grant_type' => 'refresh_token',
                'client_id' => $codeOnlyId,
                'refresh_token' => $forgedForCodeOnly,
            ], $service))['error']
        );
        self::assertArrayHasKey('refresh_token', $allowed);
        self::assertSame(
            200,
            $this->tokenResponse([
                'grant_type' => 'refresh_token',
                'client_id' => $bothId,
                'refresh_token' => $allowed['refresh_token'],
            ], $service)->getStatusCode()
        );
    }

    public function testDiscoveryAdvertisesOnlyImplementedGrants(): void
    {
        $discovery = new DiscoveryMetadata(Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://mcp.example.test',
        ]));
        self::assertSame(
            ['authorization_code', 'refresh_token'],
            $discovery->authorizationServerMetadata()['grant_types_supported']
        );
        self::assertSame(
            Authorization::SUPPORTED_GRANT_TYPES,
            $discovery->authorizationServerMetadata()['grant_types_supported']
        );

        $this->registerClient(self::CLIENT_ID);
        self::assertSame(
            'unsupported_grant_type',
            $this->decode($this->tokenResponse([
                'grant_type' => 'client_credentials',
                'client_id' => self::CLIENT_ID,
            ]))['error']
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true);
        self::assertIsArray($decoded);

        return $decoded;
    }

    private function service(): Authorization
    {
        return new Authorization(
            $this->repository,
            Config::fromArray([
                'roundcube_mcp_oauth_key_dir' => $this->dir,
                'roundcube_mcp_access_token_ttl' => 900,
                'roundcube_mcp_refresh_token_ttl' => 2592000,
            ])
        );
    }

    private function registerClient(string $clientId): void
    {
        $this->repository->upsertClient($clientId, 'Synthetic', self::REDIRECT_URI, false, null);
    }

    /**
     * @return array<string, mixed>
     */
    private function issueTokens(
        string $clientId,
        string $scope = 'mail.read',
        ?Authorization $service = null
    ): array {
        $server = ($service ?? $this->service())->authorizationServer();
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => self::REDIRECT_URI,
            'scope' => $scope,
            'state' => 'synthetic-state',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
        $authorizationRequest = $server->validateAuthorizationRequest(
            $this->factory->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=authorize&' . $query)
        );
        $user = new User();
        $user->setIdentifier(self::USER_ID);
        $authorizationRequest->setUser($user);
        $authorizationRequest->setAuthorizationApproved(true);

        $redirect = $server->completeAuthorizationRequest($authorizationRequest, new Response());
        $location = $redirect->getHeaderLine('Location');
        $parts = parse_url($location);
        self::assertIsArray($parts);
        parse_str((string) ($parts['query'] ?? ''), $redirectParams);
        self::assertIsString($redirectParams['code'] ?? null);

        $response = $server->respondToAccessTokenRequest(
            $this->tokenRequest([
                'grant_type' => 'authorization_code',
                'client_id' => $clientId,
                'redirect_uri' => self::REDIRECT_URI,
                'code' => $redirectParams['code'],
                'code_verifier' => $verifier,
            ]),
            new Response()
        );
        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->decode($response);
    }

    /**
     * @param array<string, string> $body
     */
    private function tokenRequest(array $body): \Psr\Http\Message\ServerRequestInterface
    {
        return $this->factory->createServerRequest('POST', 'https://mcp.example.test/mcp.php?route=token')
            ->withParsedBody($body);
    }

    private function refresh(string $refreshToken, string $clientId, ?string $scope = null): ResponseInterface
    {
        $body = [
            'grant_type' => 'refresh_token',
            'client_id' => $clientId,
            'refresh_token' => $refreshToken,
        ];
        if ($scope !== null) {
            $body['scope'] = $scope;
        }

        return $this->tokenResponse($body);
    }

    /**
     * @param array<string, string> $body
     */
    private function tokenResponse(array $body, ?Authorization $service = null): ResponseInterface
    {
        try {
            return ($service ?? $this->service())->authorizationServer()->respondToAccessTokenRequest(
                $this->tokenRequest($body),
                new Response()
            );
        } catch (OAuthServerException $e) {
            return $e->generateHttpResponse(new Response());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readRefreshToken(string $token): array
    {
        $decoded = json_decode(Crypto::decrypt($token, $this->encryptionKey), true);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $mutator
     */
    private function rewriteRefreshToken(string $token, callable $mutator): string
    {
        return Crypto::encrypt(json_encode($mutator($this->readRefreshToken($token))), $this->encryptionKey);
    }
}
