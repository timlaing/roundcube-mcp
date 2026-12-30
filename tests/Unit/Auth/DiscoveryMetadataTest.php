<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\DiscoveryMetadata;
use RoundcubeMcp\Config;

final class DiscoveryMetadataTest extends TestCase
{
    public function testDerivesMetadataForPathPrefixedBaseUrl(): void
    {
        $discovery = new DiscoveryMetadata(Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://mail.example.test/plugins/roundcube_mcp/',
            'roundcube_mcp_allowed_scopes' => ['mail.read', 'folders.read'],
        ]));

        self::assertSame('https://mail.example.test/plugins/roundcube_mcp', $discovery->issuer());
        self::assertSame(
            'https://mail.example.test/plugins/roundcube_mcp/mcp.php?route=mcp',
            $discovery->resource()
        );
        self::assertSame(
            'https://mail.example.test/.well-known/oauth-protected-resource'
                . '/plugins/roundcube_mcp/mcp.php?route=mcp',
            $discovery->protectedResourceMetadataUrl()
        );
        self::assertSame(
            'https://mail.example.test/.well-known/oauth-authorization-server/plugins/roundcube_mcp',
            $discovery->authorizationServerMetadataUrl()
        );
        self::assertSame([
            '/.well-known/oauth-protected-resource' => 'https://mail.example.test',
            '/.well-known/oauth-protected-resource/plugins/roundcube_mcp'
                => 'https://mail.example.test/plugins/roundcube_mcp',
            '/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php'
                => 'https://mail.example.test/plugins/roundcube_mcp/mcp.php',
            '/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=mcp'
                => 'https://mail.example.test/plugins/roundcube_mcp/mcp.php?route=mcp',
        ], $discovery->protectedResourceWellKnownPaths());
        self::assertSame([
            '/.well-known/oauth-authorization-server',
            '/.well-known/oauth-authorization-server/plugins/roundcube_mcp',
        ], $discovery->authorizationServerWellKnownPaths());

        $expected = [
            'resource' => 'https://mail.example.test/plugins/roundcube_mcp/mcp.php?route=mcp',
            'authorization_servers' => ['https://mail.example.test/plugins/roundcube_mcp'],
            'scopes_supported' => ['mail.read', 'folders.read'],
            'bearer_methods_supported' => ['header'],
        ];
        self::assertSame($expected, $discovery->protectedResourceMetadata());
        self::assertSame(
            $expected,
            $discovery->protectedResourceMetadata(
                '/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=mcp'
            )
        );
        self::assertSame(
            'https://mail.example.test',
            $discovery->protectedResourceMetadata('/.well-known/oauth-protected-resource')['resource']
        );
        self::assertSame(
            'https://mail.example.test/plugins/roundcube_mcp',
            $discovery->protectedResourceMetadata(
                '/.well-known/oauth-protected-resource/plugins/roundcube_mcp'
            )['resource']
        );
        self::assertSame([], $discovery->protectedResourceMetadata('/.well-known/oauth-protected-resource/other'));
        self::assertSame([], $discovery->protectedResourceMetadata(
            '/.well-known/oauth-protected-resource/plugins/roundcube_mcp/mcp.php?route=evil'
        ));

        self::assertSame([
            'issuer' => 'https://mail.example.test/plugins/roundcube_mcp',
            'authorization_endpoint' => 'https://mail.example.test/plugins/roundcube_mcp/mcp.php?route=authorize',
            'token_endpoint' => 'https://mail.example.test/plugins/roundcube_mcp/mcp.php?route=token',
            'revocation_endpoint' => 'https://mail.example.test/plugins/roundcube_mcp/mcp.php?route=revoke',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic'],
            'scopes_supported' => ['mail.read', 'folders.read'],
        ], $discovery->authorizationServerMetadata());
        self::assertArrayNotHasKey('registration_endpoint', $discovery->authorizationServerMetadata());

        self::assertSame(
            'Bearer resource_metadata="https://mail.example.test/.well-known/oauth-protected-resource'
                . '/plugins/roundcube_mcp/mcp.php?route=mcp", scope="mail.read folders.read"',
            $discovery->challengeHeader()
        );
    }

    public function testDerivesOriginOnlyPathsAndPorts(): void
    {
        $discovery = new DiscoveryMetadata(Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://mail.example.test:8443',
        ]));

        self::assertSame('https://mail.example.test:8443', $discovery->issuer());
        self::assertSame(
            'https://mail.example.test:8443/mcp.php?route=mcp',
            $discovery->resource()
        );
        self::assertSame(
            'https://mail.example.test:8443/.well-known/oauth-protected-resource/mcp.php?route=mcp',
            $discovery->protectedResourceMetadataUrl()
        );
        self::assertSame(
            'https://mail.example.test:8443/.well-known/oauth-authorization-server',
            $discovery->authorizationServerMetadataUrl()
        );
        self::assertSame([
            '/.well-known/oauth-protected-resource' => 'https://mail.example.test:8443',
            '/.well-known/oauth-protected-resource/mcp.php'
                => 'https://mail.example.test:8443/mcp.php',
            '/.well-known/oauth-protected-resource/mcp.php?route=mcp'
                => 'https://mail.example.test:8443/mcp.php?route=mcp',
        ], $discovery->protectedResourceWellKnownPaths());
        self::assertSame(
            ['/.well-known/oauth-authorization-server'],
            $discovery->authorizationServerWellKnownPaths()
        );
    }

    public function testFailClosedWhenBaseUrlIsUnsetOrInvalid(): void
    {
        $invalid = [
            null,
            '',
            'http://mail.example.test',
            'mail.example.test',
            'https://',
            'https://user:pass@mail.example.test',
            'https://mail.example.test?x=1',
            'https://mail.example.test#frag',
            'https://bad host',
            'https://mail.example.test:99999',
            42,
        ];

        foreach ($invalid as $value) {
            $discovery = new DiscoveryMetadata(Config::fromArray([
                'roundcube_mcp_public_base_url' => $value,
            ]));

            self::assertSame('', $discovery->issuer());
            self::assertSame('', $discovery->resource(), var_export($value, true));
            self::assertSame('', $discovery->protectedResourceMetadataUrl());
            self::assertSame('', $discovery->authorizationServerMetadataUrl());
            self::assertSame('', $discovery->challengeHeader());
            self::assertSame([], $discovery->protectedResourceWellKnownPaths());
            self::assertSame([], $discovery->authorizationServerWellKnownPaths());
            self::assertSame([], $discovery->protectedResourceMetadata());
            self::assertSame([], $discovery->authorizationServerMetadata());
            self::assertSame([], $discovery->protectedResourceMetadata('/.well-known/oauth-protected-resource'));
        }
    }

    public function testChallengeQuotesScopeValues(): void
    {
        $discovery = new DiscoveryMetadata(Config::fromArray([
            'roundcube_mcp_public_base_url' => 'https://mail.example.test',
            'roundcube_mcp_allowed_scopes' => ['mail.read"', 'folders.read'],
        ]));

        self::assertSame(
            'Bearer resource_metadata="https://mail.example.test'
                . '/.well-known/oauth-protected-resource/mcp.php?route=mcp", '
                . 'scope="mail.read\\" folders.read"',
            $discovery->challengeHeader()
        );
    }
}
