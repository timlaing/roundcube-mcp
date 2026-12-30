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
        self::assertFalse($config->allowCimd());
        self::assertSame(300, $config->cimdCacheTtl());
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
            'roundcube_mcp_allow_cimd' => true,
            'roundcube_mcp_cimd_cache_ttl' => 120,
        ]);

        self::assertTrue($config->enabled());
        self::assertFalse($config->readOnly());
        self::assertTrue($config->allowSend());
        self::assertTrue($config->allowCimd());
        self::assertSame(120, $config->cimdCacheTtl());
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
            'roundcube_mcp_allow_cimd' => 'true',
        ]);

        self::assertFalse($config->enabled());
        self::assertTrue($config->readOnly());
        self::assertFalse($config->allowSend());
        self::assertFalse($config->allowCimd());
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
        foreach ([
            'http://mail.example.test', 'mail.example.test', '', 'ftp://x', 'https://',
            'https://user:pass@mail.example.test', 'https://mail.example.test?x=1',
            'https://mail.example.test#frag', 'https://bad host',
            'https://mail.example.test:99999', 'https://mail.example.test:0',
            'https://[not-ipv6]:8443', "https://mail.example.test\r\nX: y",
            'https://...', 'https://mail.example.test../plugins', 42,
        ] as $value) {
            $config = Config::fromArray(['roundcube_mcp_public_base_url' => $value]);
            self::assertSame('', $config->publicBaseUrl());
        }
    }

    public function testBaseUrlCanonicalisesHostCaseAndTrailingDot(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_public_base_url' => 'HTTPS://MAIL.EXAMPLE.TEST:8443/Plugins/',
        ]);
        self::assertSame('https://mail.example.test:8443/Plugins', $config->publicBaseUrl());

        $fqdn = Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://mail.example.test./plugins/roundcube_mcp',
        ]);
        self::assertSame('https://mail.example.test/plugins/roundcube_mcp', $fqdn->publicBaseUrl());

        $underscore = Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://web_mail.example.test/plugins/roundcube_mcp',
        ]);
        self::assertSame('https://web_mail.example.test/plugins/roundcube_mcp', $underscore->publicBaseUrl());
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

    public function testBoundedAndListSettings(): void
    {
        $config = Config::fromArray([
            'roundcube_mcp_allowed_scopes' => ['mail.read', 42, ''],
            'roundcube_mcp_hidden_folders' => ['Private'],
            'roundcube_mcp_default_folders' => ['INBOX'],
            'roundcube_mcp_text_attachment_types' => ['text/plain'],
            'roundcube_mcp_access_token_ttl' => 600,
            'roundcube_mcp_refresh_token_ttl' => 86400,
            'roundcube_mcp_authorization_code_ttl' => 60,
            'roundcube_mcp_max_batch_messages' => 10,
            'roundcube_mcp_max_body_bytes' => 32768,
            'roundcube_mcp_max_attachment_bytes' => 1048576,
            'roundcube_mcp_max_attachment_text_bytes' => 65536,
            'roundcube_mcp_audit_retention_days' => 30,
            'roundcube_mcp_page_size_max' => 50,
            'roundcube_mcp_max_request_bytes' => 2048,
            'roundcube_mcp_request_timeout_seconds' => 15,
            'roundcube_mcp_cimd_cache_ttl' => 99999,
        ]);

        self::assertSame(['mail.read'], $config->allowedScopes());
        self::assertSame(['Private'], $config->hiddenFolders());
        self::assertSame(['INBOX'], $config->defaultFolders());
        self::assertSame(['text/plain'], $config->textAttachmentTypes());
        self::assertSame(600, $config->accessTokenTtl());
        self::assertSame(86400, $config->refreshTokenTtl());
        self::assertSame(60, $config->authorizationCodeTtl());
        self::assertSame(10, $config->maxBatchMessages());
        self::assertSame(32768, $config->maxBodyBytes());
        self::assertSame(1048576, $config->maxAttachmentBytes());
        self::assertSame(65536, $config->maxAttachmentTextBytes());
        self::assertSame(30, $config->auditRetentionDays());
        self::assertSame('Drafts', $config->stringValue('drafts_folder', 'Drafts'));
        self::assertSame(300, $config->cimdCacheTtl());
    }
}
