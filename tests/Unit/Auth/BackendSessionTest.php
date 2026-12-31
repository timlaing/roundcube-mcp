<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\BackendSession;
use RoundcubeMcp\Auth\Credentials;
use RoundcubeMcp\Config;
use RoundcubeMcp\Exception\ReauthorizationException;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class BackendSessionTest extends TestCase
{
    public function testAuthenticatesOnlyWithEnrolledCredential(): void
    {
        \rcube_db::$state = new FakeDbState();
        $keyFile = tempnam(sys_get_temp_dir(), 'rcmcp-key');
        file_put_contents($keyFile, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));

        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $credentials = new Credentials($repo, Config::fromArray([
            'roundcube_mcp_credential_key_file' => $keyFile,
        ]));
        $session = new BackendSession($credentials);
        $rcmail = \rcmail::get_instance();

        try {
            $session->authenticate($rcmail, '');
            self::fail('Expected ReauthorizationException');
        } catch (ReauthorizationException) {
            self::assertTrue(true);
        }

        $credentials->store('1', 'alice@example.test', 'backend-pw');
        $session->authenticate($rcmail, '1');
        self::assertTrue($rcmail->loginOk);

        $rcmail->loginOk = false;
        try {
            $session->authenticate($rcmail, '1');
            self::fail('Expected ReauthorizationException');
        } catch (ReauthorizationException) {
            self::assertTrue(true);
        } finally {
            $rcmail->loginOk = true;
            @unlink($keyFile);
        }
    }

    public function testAuthenticatesWithPerClientSessionDerivedBackendAndHost(): void
    {
        \rcube_db::$state = new FakeDbState();
        $keyFile = tempnam(sys_get_temp_dir(), 'rcmcp-key');
        file_put_contents($keyFile, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));

        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $credentials = new Credentials($repo, Config::fromArray([
            'roundcube_mcp_credential_key_file' => $keyFile,
        ]));
        $session = new BackendSession($credentials);
        $rcmail = \rcmail::get_instance();

        try {
            $credentials->storeForClient(
                '1',
                'https://opencode.ai/oauth/opencode/client.json',
                'alice@example.test',
                'backend-pw',
                'tls://imap-backend-2.example.test:993'
            );

            $session->authenticate($rcmail, '1', 'https://opencode.ai/oauth/opencode/client.json');
            self::assertSame([
                'user' => 'alice@example.test',
                'password' => 'backend-pw',
                'host' => 'tls://imap-backend-2.example.test:993',
            ], $rcmail->lastLogin);

            $rcmail->loginOk = false;
            try {
                $session->authenticate($rcmail, '1', 'https://opencode.ai/oauth/opencode/client.json');
                self::fail('Expected ReauthorizationException');
            } catch (ReauthorizationException) {
                self::assertTrue(true);
            }

            $rcmail->loginOk = true;
            try {
                $session->authenticate($rcmail, '1', 'other-client');
                self::fail('Expected ReauthorizationException');
            } catch (ReauthorizationException) {
                self::assertTrue(true);
            }
        } finally {
            $rcmail->loginOk = true;
            @unlink($keyFile);
        }
    }
}
