<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\DiscoveryMetadata;
use RoundcubeMcp\Auth\ResourceBinding;
use RoundcubeMcp\Config;

final class ResourceBindingTest extends TestCase
{
    public function testFromConfigAndDiscovery(): void
    {
        $config = Config::fromArray(['roundcube_mcp_public_base_url' => 'https://example.test']);
        $binding = ResourceBinding::fromConfig($config);
        self::assertSame('https://example.test/mcp.php?route=mcp', $binding->resource());
        self::assertTrue($binding->isConfigured());
        self::assertTrue($binding->matches(null));
        self::assertTrue($binding->matches(''));
        self::assertTrue($binding->matches($binding->resource()));
        self::assertFalse($binding->matches('https://other.example.test/mcp.php?route=mcp'));
    }

    public function testUnconfiguredBinding(): void
    {
        $binding = new ResourceBinding('');
        self::assertFalse($binding->isConfigured());
        self::assertTrue($binding->matches(''));
        self::assertFalse($binding->matches('https://example.test/mcp.php?route=mcp'));
        $binding->assertMatches(null);
        $this->expectException(\League\OAuth2\Server\Exception\OAuthServerException::class);
        $binding->assertMatches('https://example.test/mcp.php?route=mcp');
    }

    public function testFromDiscovery(): void
    {
        $config = Config::fromArray(['roundcube_mcp_public_base_url' => 'https://example.test']);
        $discovery = new DiscoveryMetadata($config);
        $binding = ResourceBinding::fromDiscovery($discovery);
        self::assertSame($discovery->resource(), $binding->resource());
    }
}
