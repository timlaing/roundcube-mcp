<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use JsonException;

/**
 * Hardened HTTPS fetcher for Client ID Metadata Documents (issue #57).
 *
 * HTTPS on port 443 only, no redirects, TLS verification enforced, <= 5 KiB,
 * <= 3s timeout, public resolved IPs only (pinned to prevent DNS rebinding),
 * and no requests to any URI other than the client_id itself.
 */
/**
 * @phpstan-type CimdResponse array{status: int, headers: array<string, string>, body: string}
 */
final class HttpCimdFetcher implements CimdFetcher
{
    private const MAX_BYTES = 5120;
    private const TIMEOUT_SECONDS = 3;

    /** @var (callable(string): list<string>)|null */
    private $dnsResolver;

    /** @var (callable(string, string): ?CimdResponse)|null */
    private $transport;

    /**
     * @param (callable(string): list<string>)|null $dnsResolver
     * @param (callable(string, string): ?CimdResponse)|null $transport
     */
    public function __construct(?callable $dnsResolver = null, ?callable $transport = null)
    {
        $this->dnsResolver = $dnsResolver;
        $this->transport = $transport;
    }

    public function fetch(string $url): ?array
    {
        if (!self::isValidMetadataUrl($url)) {
            return null;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $resolver = $this->dnsResolver;
        $ips = $resolver !== null ? $resolver($host) : $this->resolveHost($host);

        if ($ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return null;
            }
        }

        $pinned = str_contains($ips[0], ':') ? "[{$host}]:443:{$ips[0]}" : "{$host}:443:{$ips[0]}";
        $transport = $this->transport;
        $response = $transport !== null
            ? $transport($url, $pinned)
            : $this->curlRequest($url, $pinned);

        return $response === null
            ? null
            : self::parseResponse($response['status'], $response['headers'], $response['body']);
    }

    /**
     * @return ?CimdResponse
     */
    private function curlRequest(string $url, string $pinned): ?array
    {
        $headers = [];
        $body = '';
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, self::curlOptions($pinned, $headers, $body));

        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return $ok === false
            ? null
            : ['status' => $status, 'headers' => $headers, 'body' => $body];
    }

    /**
     * Build the hardened cURL options, including size-capped body and header collectors.
     *
     * @param array<string, string> $headers Populated with lowercased response headers.
     * @param string                $body    Populated with the response body, bounded to 5 KiB.
     * @return array<int, mixed>
     */
    public static function curlOptions(string $pinned, array &$headers, string &$body): array
    {
        return [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => [$pinned],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                $length = strlen($chunk);
                if (strlen($body) + $length > self::MAX_BYTES) {
                    return 0;
                }
                $body .= $chunk;

                return $length;
            },
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$headers): int {
                $length = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return $length;
            },
        ];
    }

    /**
     * Strict validation of a client_id metadata URL.
     */
    public static function isValidMetadataUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > 512 || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || strlen($host) > 253 || str_ends_with($host, '.')) {
            return false;
        }

        $path = $parts['path'] ?? '';
        if (
            !str_starts_with($path, '/') || $path === '/'
            || str_contains($path, '//') || str_contains($path, '..')
        ) {
            return false;
        }

        // IP literals are not valid CIMD hosts; DNS resolution is mandatory so
        // the fetcher can validate and pin every resolved address.
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return false;
        }

        if (
            $host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal')
        ) {
            return false;
        }

        return preg_match(
            '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/',
            $host
        ) === 1;
    }

    /**
     * Reject private, loopback, link-local, reserved, CGNAT and mapped IPs.
     */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            $a = ord($packed[0]);
            $b = ord($packed[1]);
            $c = ord($packed[2]);

            // 224/4 multicast + 240/4 reserved, 100.64/10 CGNAT,
            // 192.0.0/24, 192.0.2/24, 192.88.99/24, 198.18/15,
            // 198.51.100/24, 203.0.113/24.
            if (
                $a >= 224
                || ($a === 100 && $b >= 64 && $b <= 127)
                || ($a === 192 && $b === 0 && $c === 0)
                || ($a === 192 && $b === 0 && $c === 2)
                || ($a === 192 && $b === 88 && $c === 99)
                || ($a === 198 && ($b === 18 || $b === 19))
                || ($a === 198 && $b === 51 && $c === 100)
                || ($a === 203 && $b === 0 && $c === 113)
            ) {
                return false;
            }

            return true;
        }

        if (strlen($packed) !== 16) {
            return false;
        }

        $a = ord($packed[0]);
        $b = ord($packed[1]);
        $c = ord($packed[2]);
        $d = ord($packed[3]);

        // ff00::/8 multicast, ::ffff:0:0/96 (IPv4-mapped), 64:ff9b::/96 (NAT64),
        // 100::/64 (discard),
        // 2001::/32 (Teredo), 2001:db8::/32 (docs), 2002::/16 (6to4).
        if (
            $a >= 0xff
            || (
                $a === 0 && $b === 0 && $c === 0 && $d === 0
                && substr($packed, 4, 6) === str_repeat("\0", 6)
                && ord($packed[10]) === 0xff && ord($packed[11]) === 0xff
            )
            || ($a === 0x00 && $b === 0x64 && $c === 0xff && $d === 0x9b)
            || ($a === 0x01 && $b === 0x00 && substr($packed, 2, 6) === str_repeat("\0", 6))
            || ($a === 0x20 && $b === 0x01 && $c === 0x00 && $d === 0x00)
            || ($a === 0x20 && $b === 0x01 && $c === 0x0d && $d === 0xb8)
            || ($a === 0x20 && $b === 0x02)
        ) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, string> $headers Lowercased header names.
     * @return array{document: array<string, mixed>, maxAge: int|null}|null
     */
    public static function parseResponse(int $status, array $headers, string $body): ?array
    {
        if ($status !== 200 || strlen($body) > self::MAX_BYTES) {
            return null;
        }

        $contentType = strtolower(trim((string) ($headers['content-type'] ?? '')));
        if ($contentType !== '') {
            $mediaType = trim(explode(';', $contentType)[0]);
            if ($mediaType !== 'application/json' && !str_ends_with($mediaType, '+json')) {
                return null;
            }
        }

        try {
            $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($decoded) || array_is_list($decoded)) {
            return null;
        }

        return ['document' => $decoded, 'maxAge' => self::cacheMaxAge($headers)];
    }

    /**
     * @param array<string, string> $headers
     */
    private static function cacheMaxAge(array $headers): int
    {
        $cacheControl = strtolower((string) ($headers['cache-control'] ?? ''));
        if (preg_match('/\b(?:no-store|no-cache|private)\b/', $cacheControl) === 1) {
            return 0;
        }
        if (preg_match('/\bmax-age\s*=\s*(\d+)/', $cacheControl, $matches) === 1) {
            return (int) $matches[1];
        }

        $expires = isset($headers['expires']) ? strtotime($headers['expires']) : false;

        return $expires === false ? 0 : max(0, $expires - time());
    }

    /**
     * @return list<string>
     */
    private function resolveHost(string $host): array
    {
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (!is_array($records)) {
            return [];
        }

        $ips = [];
        foreach ($records as $record) {
            if (isset($record['ip']) && is_string($record['ip'])) {
                $ips[] = $record['ip'];
            } elseif (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return $ips;
    }
}
