<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\Credentials;
use RoundcubeMcp\Config;
use RoundcubeMcp\Exception\PluginException;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class CredentialsTest extends TestCase
{
    private string $keyFile;

    protected function setUp(): void
    {
        \rcube_db::$state = new FakeDbState();
        $this->keyFile = tempnam(sys_get_temp_dir(), 'rcmcp-key');
        file_put_contents($this->keyFile, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));
    }

    protected function tearDown(): void
    {
        @unlink($this->keyFile);
    }

    public function testStoreRetrieveUpdateRevokeAndTamperDetection(): void
    {
        $service = $this->credentials(true);

        self::assertFalse($service->hasCredential('1'));
        self::assertNull($service->retrieve('1'));

        $service->store('1', 'alice@example.test', 'backend-secret');
        self::assertTrue($service->hasCredential('1'));
        self::assertSame(
            ['backend_user' => 'alice@example.test', 'secret' => 'backend-secret'],
            $service->retrieve('1')
        );

        // Verify ciphertext does not contain the cleartext secret.
        $rows = \rcube_db::$state->rows['roundcube_mcp_credentials'];
        self::assertStringNotContainsString('backend-secret', (string) $rows[0]['secret']);

        $service->store('1', 'alice2@example.test', 'new-secret');
        self::assertSame('new-secret', $service->retrieve('1')['secret']);

        // Tamper with ciphertext.
        \rcube_db::$state->rows['roundcube_mcp_credentials'][0]['secret'] = base64_encode(str_repeat('x', 64));
        self::assertNull($service->retrieve('1'));

        $service->store('1', 'alice@example.test', 'secret');
        $service->revoke('1');
        self::assertFalse($service->hasCredential('1'));
    }

    public function testMissingKeyFailsClosed(): void
    {
        $this->expectException(PluginException::class);
        $this->credentials(false)->store('1', 'alice@example.test', 'secret');
    }

    private function credentials(bool $withKey): Credentials
    {
        $config = Config::fromArray([
            'roundcube_mcp_credential_key_file' => $withKey ? $this->keyFile : '',
        ]);

        return new Credentials(new Repository(static fn (): \rcube_db => new \rcube_db()), $config);
    }
}
