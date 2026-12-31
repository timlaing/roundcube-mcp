<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\SessionBackend;

final class SessionBackendTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    public function testExtractsSessionBackendCredentialsAndHostSpec(): void
    {
        $rcmail = \rcmail::get_instance();
        $rcmail->user->ID = '42';
        $_SESSION['username'] = 'alice@example.test';
        $_SESSION['password'] = base64_encode('backend-pw');
        $_SESSION['storage_host'] = 'imap-backend-2.example.test';
        $_SESSION['storage_port'] = 993;
        $_SESSION['storage_ssl'] = 'tls';

        self::assertSame([
            'backend_user' => 'alice@example.test',
            'secret' => 'backend-pw',
            'host' => 'tls://imap-backend-2.example.test:993',
        ], SessionBackend::fromRcmail($rcmail));
    }

    public function testFailsClosedWhenSessionDataIsMissing(): void
    {
        $rcmail = \rcmail::get_instance();
        $rcmail->user->ID = '42';
        self::assertNull(SessionBackend::fromRcmail($rcmail));

        $_SESSION['username'] = 'alice@example.test';
        $_SESSION['password'] = base64_encode('backend-pw');
        $_SESSION['storage_host'] = 'imap.example.test';
        $_SESSION['password'] = 'not-base64!!!';
        self::assertNull(SessionBackend::fromRcmail($rcmail));
    }
}
