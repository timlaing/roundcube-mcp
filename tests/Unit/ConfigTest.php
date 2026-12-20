<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Config;

final class ConfigTest extends TestCase
{
    public function testDefaultsAreSafe(): void
    {
        $config = Config::fromArray([]);

        self::assertFalse($config->enabled());
        self::assertTrue($config->readOnly());
        self::assertFalse($config->allowSend());
        self::assertFalse($config->allowAttachments());
        self::assertTrue($config->allowContacts());
        self::assertSame('', $config->publicBaseUrl());
        self::assertSame(10, $config->sendLimitPerHour());
        self::assertSame(25, $config->pageSizeDefault());
        self::assertSame(100, $config->pageSizeMax());
        self::assertSame(1048576, $config->maxRequestBytes());
        self::assertSame(30, $config->requestTimeoutSeconds());
        self::assertSame([], $config->trustedProxies());
    }

    public function testExplicitValuesAreRead(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_enabled' => true,
            'roundcube_mcp_read_only' => false,
            'roundcube_mcp_allow_send' => true,
            'roundcube_mcp_public_base_url' => 'https://mail.example.test/mcp/',
            'roundcube_mcp_send_limit_per_hour' => 3,
            'roundcube_mcp_trusted_proxies' => ['127.0.0.1', ' 10.0.0.1 '],
        ]);

        self::assertTrue($config->enabled());
        self::assertFalse($config->readOnly());
        self::assertTrue($config->allowSend());
        self::assertSame('https://mail.example.test/mcp', $config->publicBaseUrl());
        self::assertSame(3, $config->sendLimitPerHour());
        self::assertSame(['127.0.0.1', '10.0.0.1'], $config->trustedProxies());
    }

    public function testAmbiguousBooleansFallBackToSafeDefaults(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_enabled' => 'yes',
            'roundcube_mcp_read_only' => 0,
            'roundcube_mcp_allow_send' => 1,
        ]);

        self::assertFalse($config->enabled());
        self::assertTrue($config->readOnly());
        self::assertFalse($config->allowSend());
    }

    public function testOutOfRangeIntegersFallBackToDefaults(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_send_limit_per_hour' => -5,
            'roundcube_mcp_max_request_bytes' => 0,
            'roundcube_mcp_page_size_default' => 'not-a-number',
        ]);

        self::assertSame(10, $config->sendLimitPerHour());
        self::assertSame(1048576, $config->maxRequestBytes());
        self::assertSame(25, $config->pageSizeDefault());
    }

    public function testNumericStringsAreAccepted(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_send_limit_per_hour' => '7',
            'roundcube_mcp_request_timeout_seconds' => '45',
        ]);

        self::assertSame(7, $config->sendLimitPerHour());
        self::assertSame(45, $config->requestTimeoutSeconds());
    }

    public function testInsecureOrMalformedBaseUrlIsRejected(): void
    {
        foreach (['http://mail.example.test', 'mail.example.test', '', 'ftp://x', 42] as $value) {
            $config = Config::fromArray(['roundcube_mcp_public_base_url' => $value]);
            self::assertSame('', $config->publicBaseUrl());
        }
    }

    public function testTrustedProxiesFilterInvalidEntries(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_trusted_proxies' => ['127.0.0.1', 42, null, ''],
        ]);

        self::assertSame(['127.0.0.1'], $config->trustedProxies());
        self::assertSame(
            [],
            Config::fromArray(['roundcube_mcp_trusted_proxies' => '127.0.0.1'])->trustedProxies()
        );
    }
}
