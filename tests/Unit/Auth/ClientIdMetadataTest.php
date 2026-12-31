<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\ClientIdMetadata;
use RoundcubeMcp\Auth\Entities\Client;
use RoundcubeMcp\Config;
use RoundcubeMcp\Tests\Support\FakeCimdCache;
use RoundcubeMcp\Tests\Support\FakeCimdFetcher;

final class ClientIdMetadataTest extends TestCase
{
    private const CLIENT_ID = 'https://client.example.test/oauth/client.json';

    /**
     * @return array<string, mixed>
     */
    private static function document(): array
    {
        return [
            'client_id' => self::CLIENT_ID,
            'client_name' => 'Synthetic MCP Client',
            'redirect_uris' => ['http://127.0.0.1/callback', 'http://localhost/callback', 'https://client.example.test/cb'],
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'logo_uri' => 'https://client.example.test/logo.png',
        ];
    }

    public function testResolvesValidPublicPkceDocumentAndCachesIt(): void
    {
        $config = Config::fromArray(['roundcube_mcp_allow_cimd' => true]);
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, self::document(), 120);
        $cache = new FakeCimdCache();
        $resolver = new ClientIdMetadata($config, $fetcher, $cache);

        $client = $resolver->resolve(self::CLIENT_ID);
        self::assertInstanceOf(Client::class, $client);
        self::assertSame(self::CLIENT_ID, $client->getIdentifier());
        self::assertSame('Synthetic MCP Client', $client->getName());
        self::assertSame(
            ['http://127.0.0.1/callback', 'http://localhost/callback', 'https://client.example.test/cb'],
            $client->getRedirectUri()
        );
        self::assertFalse($client->isConfidential());
        self::assertTrue($client->supportsGrantType('authorization_code'));
        self::assertTrue($client->supportsGrantType('refresh_token'));
        self::assertFalse($client->supportsGrantType('client_credentials'));
        self::assertArrayHasKey(hash('sha256', self::CLIENT_ID), $cache->entries);

        $cached = $resolver->resolve(self::CLIENT_ID);
        self::assertSame(1, $fetcher->calls);
        self::assertSame(self::CLIENT_ID, $cached?->getIdentifier());
    }

    public function testCachesDocumentWhenHttpHeadersOmitFreshness(): void
    {
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, self::document(), null);
        $cache = new FakeCimdCache();
        $resolver = new ClientIdMetadata(
            Config::fromArray(['roundcube_mcp_allow_cimd' => true, 'roundcube_mcp_cimd_cache_ttl' => 120]),
            $fetcher,
            $cache
        );

        self::assertInstanceOf(Client::class, $resolver->resolve(self::CLIENT_ID));
        self::assertArrayHasKey(hash('sha256', self::CLIENT_ID), $cache->entries);
        self::assertInstanceOf(Client::class, $resolver->resolve(self::CLIENT_ID));
        self::assertSame(1, $fetcher->calls);
    }

    public function testZeroTtlBypassesCacheReads(): void
    {
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, self::document());
        $cache = new FakeCimdCache();
        $cache->set(hash('sha256', self::CLIENT_ID), [
            'identifier' => self::CLIENT_ID,
            'name' => 'Stale Name',
            'redirectUris' => ['http://127.0.0.1/callback'],
            'grantTypes' => ['authorization_code'],
        ], 300);
        $resolver = new ClientIdMetadata(
            Config::fromArray(['roundcube_mcp_allow_cimd' => true, 'roundcube_mcp_cimd_cache_ttl' => 0]),
            $fetcher,
            $cache
        );

        $client = $resolver->resolve(self::CLIENT_ID);
        self::assertInstanceOf(Client::class, $client);
        self::assertSame('Synthetic MCP Client', $client->getName());
        self::assertSame(1, $fetcher->calls);
    }

    public function testDisabledGateAndInvalidUrlsFailClosed(): void
    {
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, self::document());
        $cache = new FakeCimdCache();

        $disabled = new ClientIdMetadata(Config::fromArray(['roundcube_mcp_allow_cimd' => false]), $fetcher, $cache);
        self::assertNull($disabled->resolve(self::CLIENT_ID));
        self::assertSame([], $cache->entries);

        $enabled = new ClientIdMetadata(Config::fromArray(['roundcube_mcp_allow_cimd' => true]), $fetcher, $cache);
        foreach (['http://client.example.test/client.json', 'https://127.0.0.1/client.json', 'codex'] as $bad) {
            self::assertNull($enabled->resolve($bad), $bad);
        }
        self::assertSame([], $cache->entries);
    }

    public static function invalidDocumentProvider(): array
    {
        $cases = [
            'mismatched client_id' => ['client_id' => 'https://other.example.test/client.json'],
            'missing client_name' => ['client_name' => ''],
            'control chars in name' => ['client_name' => "Bad\nName"],
            'missing redirect_uris' => ['redirect_uris' => []],
            'too many redirect_uris' => ['redirect_uris' => [
                'https://a.test/1', 'https://a.test/2', 'https://a.test/3',
                'https://a.test/4', 'https://a.test/5', 'https://a.test/6',
            ]],
            'non-list redirect_uris' => ['redirect_uris' => ['a' => 'https://a.test/1']],
            'ftp redirect_uri' => ['redirect_uris' => ['ftp://client.example.test/cb']],
            'wildcard redirect_uri' => ['redirect_uris' => ['https://*.example.test/cb']],
            'fragmented redirect_uri' => ['redirect_uris' => ['https://client.example.test/cb#frag']],
            'userinfo redirect_uri' => ['redirect_uris' => ['https://user@client.example.test/cb']],
            'private IP redirect_uri' => ['redirect_uris' => ['http://192.168.1.10/cb']],
            'unknown grant type' => ['grant_types' => ['authorization_code', 'client_credentials']],
            'missing auth code grant' => ['grant_types' => ['refresh_token']],
            'wrong response_types' => ['response_types' => ['code', 'token']],
            'confidential auth method' => ['token_endpoint_auth_method' => 'client_secret_basic'],
            'private_key_jwt' => ['token_endpoint_auth_method' => 'private_key_jwt'],
            'missing auth method' => ['token_endpoint_auth_method' => null],
        ];

        $out = [];
        foreach ($cases as $name => $overrides) {
            $document = array_merge(self::document(), $overrides);
            if (
                array_key_exists('token_endpoint_auth_method', $overrides)
                && $overrides['token_endpoint_auth_method'] === null
            ) {
                unset($document['token_endpoint_auth_method']);
            }
            $out[$name] = [$document];
        }

        return $out;
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidDocumentProvider')]
    public function testInvalidDocumentsFailClosedAndAreNeverCached(array $document): void
    {
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, $document);
        $cache = new FakeCimdCache();
        $resolver = new ClientIdMetadata(
            Config::fromArray(['roundcube_mcp_allow_cimd' => true]),
            $fetcher,
            $cache
        );

        self::assertNull($resolver->resolve(self::CLIENT_ID));
        self::assertSame([], $cache->entries);
    }

    public function testFetchFailureIsNotCached(): void
    {
        $fetcher = new FakeCimdFetcher();
        $cache = new FakeCimdCache();
        $resolver = new ClientIdMetadata(
            Config::fromArray(['roundcube_mcp_allow_cimd' => true]),
            $fetcher,
            $cache
        );

        self::assertNull($resolver->resolve(self::CLIENT_ID));
        self::assertSame([], $cache->entries);
    }

    public function testHttpCacheHeadersBoundConfiguredTtl(): void
    {
        $fetcher = new FakeCimdFetcher();
        $fetcher->add(self::CLIENT_ID, self::document(), 60);
        $cache = new class implements \RoundcubeMcp\Auth\CimdCache {
            public ?int $writtenTtl = null;

            public function get(string $key): ?array
            {
                return null;
            }

            public function set(string $key, array $entity, int $ttl): void
            {
                $this->writtenTtl = $ttl;
            }
        };
        $resolver = new ClientIdMetadata(
            Config::fromArray(['roundcube_mcp_allow_cimd' => true, 'roundcube_mcp_cimd_cache_ttl' => 300]),
            $fetcher,
            $cache
        );

        self::assertInstanceOf(Client::class, $resolver->resolve(self::CLIENT_ID));
        self::assertSame(60, $cache->writtenTtl);

        $noStore = new FakeCimdFetcher();
        $noStore->add(self::CLIENT_ID, self::document(), 0);
        $emptyCache = new FakeCimdCache();
        $resolver2 = new ClientIdMetadata(
            Config::fromArray(['roundcube_mcp_allow_cimd' => true]),
            $noStore,
            $emptyCache
        );
        self::assertInstanceOf(Client::class, $resolver2->resolve(self::CLIENT_ID));
        self::assertSame([], $emptyCache->entries);
    }
}
