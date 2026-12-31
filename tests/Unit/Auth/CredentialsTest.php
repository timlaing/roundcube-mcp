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

    public function testClientBackendStoreRetrieveUpdateDeleteAndTamperDetection(): void
    {
        $service = $this->credentials(true);
        $client = 'https://opencode.ai/oauth/opencode/client.json';
        $host = 'tls://imap-backend.example.test:993';

        self::assertNull($service->retrieveForClient('1', $client));
        $service->storeForClient('1', $client, 'alice@example.test', 'backend-secret', $host);
        self::assertSame([
            'backend_user' => 'alice@example.test',
            'secret' => 'backend-secret',
            'host' => $host,
        ], $service->retrieveForClient('1', $client));
        self::assertNull($service->retrieveForClient('1', 'other-client'));

        $rows = \rcube_db::$state->rows['roundcube_mcp_client_backends'];
        self::assertStringNotContainsString('backend-secret', (string) $rows[0]['secret']);

        // Update path for the same user/client pair.
        $service->storeForClient('1', $client, 'bob@example.test', 'new-secret', 'ssl://imap2.example.test:993');
        self::assertSame([
            'backend_user' => 'bob@example.test',
            'secret' => 'new-secret',
            'host' => 'ssl://imap2.example.test:993',
        ], $service->retrieveForClient('1', $client));

        // Tamper with ciphertext.
        \rcube_db::$state->rows['roundcube_mcp_client_backends'][0]['secret'] = base64_encode(str_repeat('x', 64));
        self::assertNull($service->retrieveForClient('1', $client));

        $service->storeForClient('1', $client, 'alice@example.test', 'secret', $host);
        $service->storeForClient('1', 'second-client', 'alice@example.test', 'secret', $host);
        $service->deleteForClient('1', $client);
        self::assertNull($service->retrieveForClient('1', $client));
        self::assertNotNull($service->retrieveForClient('1', 'second-client'));

        $service->deleteAllForUser('1');
        self::assertNull($service->retrieveForClient('1', 'second-client'));
    }

    public function testClientBackendInvalidInputsAndMissingKeyFailClosed(): void
    {
        $service = $this->credentials(true);
        self::assertNull($service->retrieveForClient('', 'codex'));
        self::assertNull($service->retrieveForClient('1', ''));
        $service->deleteForClient('', 'codex');
        $service->deleteAllForUser('');

        try {
            $service->storeForClient('', 'codex', 'alice@example.test', 'secret', 'ssl://imap.example.test:993');
            self::fail('Expected PluginException');
        } catch (PluginException) {
            self::assertTrue(true);
        }

        \rcube_db::$state->rows['roundcube_mcp_client_backends'] = [[
            'backend_user' => '',
            'backend_host' => '',
            'secret' => 'not-base64!!!',
            'nonce' => 'not-base64!!!',
        ]];
        self::assertNull($service->retrieveForClient('1', 'codex'));

        $this->expectException(PluginException::class);
        $this->credentials(false)->storeForClient(
            '1',
            'codex',
            'alice@example.test',
            'secret',
            'ssl://imap.example.test:993'
        );
    }

    private function credentials(bool $withKey): Credentials
    {
        $config = Config::fromArray([
            'roundcube_mcp_credential_key_file' => $withKey ? $this->keyFile : '',
        ]);

        return new Credentials(new Repository(static fn (): \rcube_db => new \rcube_db()), $config);
    }
}
