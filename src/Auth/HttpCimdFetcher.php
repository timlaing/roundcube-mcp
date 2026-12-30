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
 *
 * @phpstan-type CimdResponse array{status: int, headers: array<string, string>, body: string}
 */
final class HttpCimdFetcher implements CimdFetcher
{
    private const MAX_BYTES = 5120;
    private const TIMEOUT_SECONDS = 3;
    // Deny lists of non-public ranges; hardcoded IPs are intentional (SSRF protection).
    private const IPV4_DENY_CIDRS = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', // NOSONAR
        '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', // NOSONAR
        '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', // NOSONAR
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4', // NOSONAR
    ];
    private const IPV6_DENY_CIDRS = [
        '::/96', '::ffff:0:0/96', '::ffff:0:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', // NOSONAR
        '100::/64', '2001::/32', '2001:db8::/32', '2002::/16', // NOSONAR
        'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8', // NOSONAR
    ];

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
        $startedAt = microtime(true);
        $pinned = $this->publicPinnedIp($url);
        if ($pinned === null) {
            return null;
        }

        // PHP's system resolver has no timeout; count its duration against the
        // total 3s budget so slow DNS never leaves time for a transport call.
        $remainingMs = (int) ((self::TIMEOUT_SECONDS - (microtime(true) - $startedAt)) * 1000);
        if ($remainingMs <= 0) {
            return null;
        }

        $transport = $this->transport;
        $response = $transport !== null
            ? $transport($url, $pinned)
            : $this->curlRequest($url, $pinned, $remainingMs);

        return $response === null
            ? null
            : self::parseResponse($response['status'], $response['headers'], $response['body']);
    }

    /**
     * Resolve the host and return the cURL pin entry, or null if any address is not public.
     */
    private function publicPinnedIp(string $url): ?string
    {
        if (!self::isValidMetadataUrl($url)) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $ips = $this->resolvedPublicIps($host);
        if ($ips === []) {
            return null;
        }

        return str_contains($ips[0], ':') ? "{$host}:443:[{$ips[0]}]" : "{$host}:443:{$ips[0]}";
    }

    /**
     * @return list<string> All resolved public IPs, or empty when any address is not public.
     */
    private function resolvedPublicIps(string $host): array
    {
        $resolver = $this->dnsResolver;
        $ips = $resolver !== null ? $resolver($host) : $this->resolveHost($host);
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return [];
            }
        }

        return $ips;
    }

    /**
     * @return ?CimdResponse
     */
    private function curlRequest(string $url, string $pinned, int $timeoutMs): ?array
    {
        $headers = [];
        $body = '';
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, self::curlOptions($pinned, $headers, $body, $timeoutMs));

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
    public static function curlOptions(
        string $pinned,
        array &$headers,
        string &$body,
        int $timeoutMs = self::TIMEOUT_SECONDS * 1000
    ): array {
        return [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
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
                    $name = strtolower(trim($parts[0]));
                    $value = trim($parts[1]);
                    $headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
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
        if (!self::hasValidMetadataAuthority($parts)) {
            return false;
        }

        return self::isValidMetadataHost((string) ($parts['host'] ?? ''))
            && self::isValidMetadataPath((string) ($parts['path'] ?? ''));
    }

    /**
     * @param array<string, mixed>|false|null $parts
     */
    private static function hasValidMetadataAuthority(mixed $parts): bool
    {
        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment'])
            && (!isset($parts['port']) || $parts['port'] === 443);
    }

    private static function isValidMetadataHost(string $host): bool
    {
        $host = strtolower($host);
        // IP literals are not valid CIMD hosts; DNS resolution is mandatory so
        // the fetcher can validate and pin every resolved address.
        if (
            $host === '' || strlen($host) > 253 || str_ends_with($host, '.')
            || filter_var($host, FILTER_VALIDATE_IP) !== false
        ) {
            return false;
        }

        $internal = $host === 'localhost' || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local') || str_ends_with($host, '.internal');

        return !$internal
            && preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/', $host) === 1;
    }

    private static function isValidMetadataPath(string $path): bool
    {
        return str_starts_with($path, '/') && $path !== '/'
            && !str_contains($path, '//') && !str_contains($path, '..');
    }

    /**
     * Reject private, loopback, link-local, reserved, CGNAT and mapped IPs.
     */
    public static function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            return self::isPublicIpv4($ip);
        }

        return strlen($packed) === 16 && self::isPublicIpv6($ip);
    }

    private static function isPublicIpv4(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !self::matchesAnyCidr($ip, self::IPV4_DENY_CIDRS);
    }

    private static function isPublicIpv6(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !self::matchesAnyCidr($ip, self::IPV6_DENY_CIDRS);
    }

    /**
     * @param list<string> $cidrs
     */
    private static function matchesAnyCidr(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::matchesCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    private static function matchesCidr(string $ip, string $cidr): bool
    {
        [$network, $prefix] = explode('/', $cidr);
        $packed = @inet_pton($ip);
        $subnet = @inet_pton($network);
        if ($packed === false || $subnet === false || strlen($packed) !== strlen($subnet)) {
            return false;
        }

        $bits = (int) $prefix;
        $fullBytes = intdiv($bits, 8);
        if (substr($packed, 0, $fullBytes) !== substr($subnet, 0, $fullBytes)) {
            return false;
        }

        $remaining = $bits % 8;
        $mask = (0xff << (8 - $remaining)) & 0xff;

        return $remaining === 0
            || (ord($packed[$fullBytes]) & $mask) === (ord($subnet[$fullBytes]) & $mask);
    }

    /**
     * @param array<string, string> $headers Lowercased header names.
     * @return array{document: array<string, mixed>, maxAge: int|null}|null
     */
    public static function parseResponse(int $status, array $headers, string $body): ?array
    {
        if ($status !== 200 || strlen($body) > self::MAX_BYTES || !self::isJsonContentType($headers)) {
            return null;
        }

        try {
            $decoded = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        return is_array($decoded) && !array_is_list($decoded)
            ? ['document' => $decoded, 'maxAge' => self::cacheMaxAge($headers)]
            : null;
    }

    /**
     * @param array<string, string> $headers
     */
    private static function isJsonContentType(array $headers): bool
    {
        $contentType = strtolower(trim((string) ($headers['content-type'] ?? '')));
        if ($contentType === '') {
            return true;
        }

        $mediaType = trim(explode(';', $contentType)[0]);

        return $mediaType === 'application/json' || str_ends_with($mediaType, '+json');
    }

    /**
     * No cache headers means no freshness bound; the configured TTL applies.
     * An invalid Expires header means already expired (RFC 9111 section 5.3).
     *
     * @param array<string, string> $headers
     */
    private static function cacheMaxAge(array $headers): ?int
    {
        $age = isset($headers['age']) ? trim($headers['age']) : '';
        $ageSeconds = $age !== '' && ctype_digit($age) ? (int) $age : 0;
        $control = self::cacheControlMaxAge(strtolower((string) ($headers['cache-control'] ?? '')));
        if ($control !== null) {
            return max(0, $control - $ageSeconds);
        }

        if (!array_key_exists('expires', $headers)) {
            return null;
        }

        $expires = strtotime((string) $headers['expires']);

        return $expires === false ? 0 : max(0, $expires - time() - $ageSeconds);
    }

    private static function cacheControlMaxAge(string $cacheControl): ?int
    {
        $directives = array_map('trim', explode(',', $cacheControl));
        foreach ($directives as $directive) {
            if (preg_match('/^(?:no-store|no-cache|private)(?:\s*=|$)/', $directive) === 1) {
                return 0;
            }
        }

        foreach ($directives as $directive) {
            if (preg_match('/^max-age\s*=\s*(\d+)$/', $directive, $matches) === 1) {
                return (int) $matches[1];
            }
        }

        return null;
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
