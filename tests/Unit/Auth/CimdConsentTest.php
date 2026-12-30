<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\CimdConsent;

final class CimdConsentTest extends TestCase
{
    public function testHostAndCimdDetection(): void
    {
        $url = 'https://Client.Example.Test/oauth/client.json';

        self::assertTrue(CimdConsent::isCimdClient($url));
        self::assertSame('client.example.test', CimdConsent::host($url));
        self::assertFalse(CimdConsent::isCimdClient('codex'));
        self::assertSame('', CimdConsent::host('codex'));
        self::assertFalse(CimdConsent::isFirstTimeHost('codex', []));
    }

    public function testFirstTimeHostWarningLogic(): void
    {
        $url = 'https://client.example.test/oauth/one.json';
        self::assertTrue(CimdConsent::isFirstTimeHost($url, []));
        self::assertTrue(CimdConsent::isFirstTimeHost($url, [
            ['client_id' => 'codex'],
            ['client_id' => 'https://other.example.test/oauth/client.json'],
        ]));

        // A different path on the same host is not a first-time host.
        self::assertFalse(CimdConsent::isFirstTimeHost($url, [
            ['client_id' => 'https://client.example.test/oauth/other.json'],
        ]));
    }
}
