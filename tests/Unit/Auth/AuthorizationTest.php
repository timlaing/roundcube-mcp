<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;
use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Config;
use RoundcubeMcp\Tests\Support\FakeCimdFetcher;
use RoundcubeMcp\Exception\PluginException;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class AuthorizationTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        \rcube_db::$state = new FakeDbState();
        $this->dir = sys_get_temp_dir() . '/rcmcp-oauth-' . bin2hex(random_bytes(6));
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

    public function testBuildsAuthorizationAndResourceServer(): void
    {
        $service = new Authorization(
            new Repository(static fn (): \rcube_db => new \rcube_db()),
            Config::fromArray([
                'roundcube_mcp_oauth_key_dir' => $this->dir,
                'roundcube_mcp_access_token_ttl' => 900,
            ])
        );

        self::assertInstanceOf(AuthorizationServer::class, $service->authorizationServer());
        self::assertInstanceOf(ResourceServer::class, $service->resourceServer());
    }

    public function testCimdCacheWorksWithReadOnlyKeyDirectory(): void
    {
        $clientId = 'https://client.example.test/oauth/client.json';
        chmod($this->dir, 0550);
        $fetcher = new FakeCimdFetcher();
        $fetcher->add($clientId, [
            'client_id' => $clientId,
            'client_name' => 'Synthetic CIMD Client',
            'redirect_uris' => ['http://127.0.0.1/callback'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ]);
        $config = Config::fromArray([
            'roundcube_mcp_oauth_key_dir' => $this->dir,
            'roundcube_mcp_allow_cimd' => true,
            'roundcube_mcp_cimd_cache_ttl' => 300,
        ]);
        $authorization = new Authorization(
            new Repository(static fn (): \rcube_db => new \rcube_db()),
            $config,
            $fetcher
        );
        $server = $authorization->authorizationServer();
        $psr17 = new \Nyholm\Psr7\Factory\Psr17Factory();
        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => 'http://127.0.0.1/callback',
            'scope' => 'mail.read',
            'state' => 'synthetic-state',
            'code_challenge' => str_repeat('a', 43),
            'code_challenge_method' => 'S256',
        ]);
        $request = $psr17->createServerRequest('GET', 'https://mcp.example.test/mcp.php?route=authorize&' . $query);

        self::assertSame($clientId, $server->validateAuthorizationRequest($request)->getClient()->getIdentifier());
        self::assertSame($clientId, $server->validateAuthorizationRequest($request)->getClient()->getIdentifier());
        self::assertSame(1, $fetcher->calls);
        self::assertSame([], glob($this->dir . '/cimd-cache*') ?: []);
    }

    public function testFailsClosedWithoutKeyDir(): void
    {
        $service = new Authorization(
            new Repository(static fn (): \rcube_db => new \rcube_db()),
            Config::fromArray([])
        );

        $this->expectException(PluginException::class);
        $service->authorizationServer();
    }
}
