<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\HttpCimdFetcher;

final class HttpCimdFetcherTest extends TestCase
{
    public function testValidMetadataUrls(): void
    {
        foreach ([
            'https://client.example.test/client.json',
            'HTTPS://client.example.test/client.json',
            'https://client.example.test:443/oauth/client.json',
        ] as $url) {
            self::assertTrue(HttpCimdFetcher::isValidMetadataUrl($url), $url);
        }
    }

    public function testInvalidMetadataUrlsFailClosed(): void
    {
        foreach ([
            '', 'codex', 'http://client.example.test/client.json',
            'https://client.example.test:8443/client.json',
            'https://user@client.example.test/client.json',
            'https://client.example.test/client.json#frag',
            'https://client.example.test/',
            'https://client.example.test/a//b.json',
            'https://client.example.test/a/../b.json',
            'https://localhost/client.json',
            'https://service.local/client.json',
            'https://internal/client.json',
            'https://127.0.0.1/client.json',
            'https://[::1]/client.json',
            'https://8.8.8.8/client.json',
            'https://10.0.0.1/client.json',
            'https://169.254.169.254/latest/meta-data',
            'https://client.example.test/client.json ',
            str_repeat('https://client.example.test/', 20) . 'a.json',
        ] as $url) {
            self::assertFalse(HttpCimdFetcher::isValidMetadataUrl($url), $url);
        }
    }

    public static function blockedIps(): array
    {
        return [
            ['0.0.0.0'], ['10.0.0.1'], ['100.64.0.1'], ['127.0.0.1'],
            ['169.254.169.254'], ['172.16.0.1'], ['192.0.0.1'], ['192.0.2.1'],
            ['192.88.99.1'], ['192.168.1.1'], ['198.18.0.1'], ['198.51.100.1'],
            ['203.0.113.1'], ['224.0.0.1'], ['240.0.0.1'],
            ['::'], ['::1'], ['::7f00:1'], ['::ffff:10.0.0.1'], ['::ffff:8.8.8.8'],
            ['::ffff:0:7f00:1'], ['64:ff9b::8.8.8.8'], ['64:ff9b:1::a00:1'],
            ['100::1'], ['2001::1'], ['2001:db8::1'], ['2002::1'],
            ['fc00::1'], ['fe80::1'], ['fec0::1'], ['ff02::1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('blockedIps')]
    public function testPrivateAndReservedIpsAreRejected(string $ip): void
    {
        self::assertFalse(HttpCimdFetcher::isPublicIp($ip), $ip);
    }

    public function testPublicIpsAreAllowed(): void
    {
        foreach (['8.8.8.8', '1.1.1.1', '2606:4700:4700::1111', '2001:4860:4860::8888'] as $ip) {
            self::assertTrue(HttpCimdFetcher::isPublicIp($ip), $ip);
        }
    }

    public function testDnsRebindingToPrivateIpAbortsBeforeTransport(): void
    {
        $fetcher = new HttpCimdFetcher(static fn (string $host): array => ['127.0.0.1']);

        self::assertNull($fetcher->fetch('https://client.example.test/client.json'));
    }

    public function testDnsResolutionFailureAborts(): void
    {
        $fetcher = new HttpCimdFetcher(static fn (string $host): array => []);

        self::assertNull($fetcher->fetch('https://client.example.test/client.json'));
    }

    public function testFetchPinsPublicIpAndParsesResponse(): void
    {
        foreach ([
            ['8.8.8.8', 'client.example.test:443:8.8.8.8'],
            ['2606:4700:4700::1111', 'client.example.test:443:[2606:4700:4700::1111]'],
        ] as [$ip, $expectedPin]) {
            $pinnedSeen = '';
            $fetcher = new HttpCimdFetcher(
                static fn (string $host): array => [$ip],
                static function (string $url, string $pinned) use (&$pinnedSeen): array {
                    $pinnedSeen = $pinned;

                    return [
                        'status' => 200,
                        'headers' => ['content-type' => 'application/json', 'cache-control' => 'max-age=30'],
                        'body' => '{"client_id":"https://client.example.test/client.json"}',
                    ];
                }
            );

            $result = $fetcher->fetch('https://client.example.test/client.json');
            self::assertSame($pinnedSeen, $expectedPin);
            self::assertSame(30, $result['maxAge']);
        }
    }

    public static function nonPublicResolvedIps(): array
    {
        return [
            ['::7f00:1'], ['::ffff:0:7f00:1'], ['64:ff9b:1::a00:1'], ['fec0::1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('nonPublicResolvedIps')]
    public function testFetchRejectsNonPublicResolvedIpsBeforeTransport(string $ip): void
    {
        $transportCalls = 0;
        $fetcher = new HttpCimdFetcher(
            static fn (string $host): array => [$ip],
            static function () use (&$transportCalls): ?array {
                $transportCalls++;

                return ['status' => 200, 'headers' => [], 'body' => '{}'];
            }
        );

        self::assertNull($fetcher->fetch('https://client.example.test/client.json'));
        self::assertSame(0, $transportCalls);
    }

    public function testSlowDnsExceedsTotalFetchBudget(): void
    {
        $transportCalls = 0;
        $fetcher = new HttpCimdFetcher(
            static function (string $host): array {
                usleep(3_100_000);

                return ['8.8.8.8'];
            },
            static function () use (&$transportCalls): ?array {
                $transportCalls++;

                return ['status' => 200, 'headers' => [], 'body' => '{}'];
            }
        );

        self::assertNull($fetcher->fetch('https://client.example.test/client.json'));
        self::assertSame(0, $transportCalls);
    }

    public function testFetchRejectsRedirectAndOversizedBody(): void
    {
        $redirect = new HttpCimdFetcher(
            static fn (string $host): array => ['8.8.8.8'],
            static fn (): array => ['status' => 302, 'headers' => ['location' => 'https://other.test/'], 'body' => '']
        );
        self::assertNull($redirect->fetch('https://client.example.test/client.json'));

        $oversized = new HttpCimdFetcher(
            static fn (string $host): array => ['8.8.8.8'],
            static fn (): array => ['status' => 200, 'headers' => [], 'body' => str_repeat('a', 6000)]
        );
        self::assertNull($oversized->fetch('https://client.example.test/client.json'));
    }

    public function testCurlOptionsHardenTransportAndCollectBoundedBody(): void
    {
        $headers = [];
        $body = '';
        $options = HttpCimdFetcher::curlOptions('client.example.test:443:8.8.8.8', $headers, $body);

        self::assertFalse($options[CURLOPT_FOLLOWLOCATION]);
        self::assertSame(0, $options[CURLOPT_MAXREDIRS]);
        self::assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        self::assertSame(3000, $options[CURLOPT_CONNECTTIMEOUT_MS]);
        self::assertSame(3000, $options[CURLOPT_TIMEOUT_MS]);
        self::assertSame('', $options[CURLOPT_PROXY]);
        self::assertSame(['client.example.test:443:8.8.8.8'], $options[CURLOPT_RESOLVE]);

        $write = $options[CURLOPT_WRITEFUNCTION];
        $header = $options[CURLOPT_HEADERFUNCTION];
        self::assertIsCallable($write);
        self::assertIsCallable($header);

        self::assertSame(
            strlen("HTTP/1.1 200 OK\r\n"),
            $header(null, "HTTP/1.1 200 OK\r\n")
        );
        self::assertSame(
            strlen("Content-Type: application/json\r\n"),
            $header(null, "Content-Type: application/json\r\n")
        );
        self::assertSame(['content-type' => 'application/json'], $headers);

        self::assertSame(
            strlen("Cache-Control: no-store\r\n"),
            $header(null, "Cache-Control: no-store\r\n")
        );
        self::assertSame(
            strlen("Cache-Control: max-age=300\r\n"),
            $header(null, "Cache-Control: max-age=300\r\n")
        );
        self::assertSame('no-store, max-age=300', $headers['cache-control']);

        $chunk = str_repeat('a', 4000);
        self::assertSame(4000, $write(null, $chunk));
        self::assertSame(0, $write(null, str_repeat('b', 2000)));
        self::assertSame(4000, strlen($body));
    }

    public function testResponseHardening(): void
    {
        $body = json_encode(['client_id' => 'https://client.example.test/client.json']);
        self::assertIsString($body);

        // Redirects and non-200 responses are rejected.
        self::assertNull(HttpCimdFetcher::parseResponse(302, ['location' => 'https://other.test/x'], $body));
        self::assertNull(HttpCimdFetcher::parseResponse(404, [], $body));

        // Oversized bodies and non-JSON media types are rejected.
        self::assertNull(HttpCimdFetcher::parseResponse(200, [], str_repeat('a', 5121)));
        self::assertNull(HttpCimdFetcher::parseResponse(200, ['content-type' => 'text/html'], $body));
        self::assertNull(HttpCimdFetcher::parseResponse(200, [], '{not json'));
        self::assertNull(HttpCimdFetcher::parseResponse(200, [], '[]'));

        $parsed = HttpCimdFetcher::parseResponse(
            200,
            ['content-type' => 'application/json; charset=utf-8', 'cache-control' => 'max-age=90'],
            $body
        );
        self::assertSame(90, $parsed['maxAge']);
        self::assertSame('https://client.example.test/client.json', $parsed['document']['client_id']);

        $noStore = HttpCimdFetcher::parseResponse(
            200,
            ['cache-control' => 'no-store, max-age=120'],
            $body
        );
        self::assertSame(0, $noStore['maxAge']);

        foreach (['x-max-age=300', 'max-age=30junk', 's-maxage=300'] as $invalid) {
            self::assertNull(
                HttpCimdFetcher::parseResponse(200, ['cache-control' => $invalid], $body)['maxAge'],
                $invalid
            );
        }
        self::assertSame(
            0,
            HttpCimdFetcher::parseResponse(200, ['cache-control' => 'no-cache="Set-Cookie", max-age=300'], $body)['maxAge']
        );
        self::assertSame(
            0,
            HttpCimdFetcher::parseResponse(200, ['cache-control' => 'private, max-age=300'], $body)['maxAge']
        );
        self::assertSame(
            45,
            HttpCimdFetcher::parseResponse(200, ['cache-control' => 'public, max-age = 45'], $body)['maxAge']
        );

        self::assertSame(
            20,
            HttpCimdFetcher::parseResponse(200, ['cache-control' => 'max-age=30', 'age' => '10'], $body)['maxAge']
        );
        self::assertSame(
            0,
            HttpCimdFetcher::parseResponse(200, ['cache-control' => 'max-age=10', 'age' => '30'], $body)['maxAge']
        );
        self::assertSame(
            0,
            HttpCimdFetcher::parseResponse(200, ['expires' => '0'], $body)['maxAge']
        );

        $noHeaders = HttpCimdFetcher::parseResponse(200, [], $body);
        self::assertNull($noHeaders['maxAge']);
    }
}
