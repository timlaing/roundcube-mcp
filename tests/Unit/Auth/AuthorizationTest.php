<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;
use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\Authorization;
use RoundcubeMcp\Config;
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
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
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
