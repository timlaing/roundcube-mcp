<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RoundcubeMcp\Config;

/**
 * RFC 8414 and RFC 9728 metadata derived from validated configuration.
 *
 * Well-known URLs are derived from the configured HTTPS public base URL
 * (RFC 8414 section 3, RFC 9728 section 3.1). Every lookup fails closed:
 * an unset or invalid base URL yields empty metadata and no challenge.
 */
final class DiscoveryMetadata
{
    public const PROTECTED_RESOURCE_WELL_KNOWN = '/.well-known/oauth-protected-resource';
    public const AUTHORIZATION_SERVER_WELL_KNOWN = '/.well-known/oauth-authorization-server';

    public function __construct(private readonly Config $config)
    {
    }

    /**
     * Configured HTTPS issuer identifier (empty when unset or invalid).
     */
    public function issuer(): string
    {
        return $this->config->publicBaseUrl();
    }

    /**
     * Canonical MCP resource identifier advertised in metadata.
     */
    public function resource(): string
    {
        $base = $this->issuer();

        return $base === '' ? '' : $base . '/mcp.php?route=mcp';
    }

    /**
     * RFC 9728 section 3.1 well-known URL for the configured resource identifier.
     */
    public function protectedResourceMetadataUrl(): string
    {
        $paths = $this->protectedResourceWellKnownPaths();
        $resource = $this->resource();

        foreach ($paths as $wellKnown => $candidate) {
            if ($candidate === $resource) {
                $parts = $this->parts();
                if ($parts === null) {
                    return '';
                }

                return $this->origin($parts) . $wellKnown;
            }
        }

        return '';
    }

    /**
     * RFC 8414 section 3 well-known URL derived from the issuer identifier.
     */
    public function authorizationServerMetadataUrl(): string
    {
        $parts = $this->parts();
        if ($parts === null) {
            return '';
        }

        return $this->origin($parts) . self::AUTHORIZATION_SERVER_WELL_KNOWN . $this->basePath($parts);
    }

    /**
     * Allowed RFC 9728 well-known paths mapped to their validated resource
     * identifier (RFC 9728 section 3.3). Keys are path plus optional query.
     *
     * @return array<string, string>
     */
    public function protectedResourceWellKnownPaths(): array
    {
        $parts = $this->parts();
        if ($parts === null) {
            return [];
        }

        $origin = $this->origin($parts);
        $basePath = $this->basePath($parts);
        $prefix = self::PROTECTED_RESOURCE_WELL_KNOWN;
        $paths = [$prefix => $origin];

        if ($basePath !== '') {
            $paths[$prefix . $basePath] = $this->issuer();
        }

        $endpoint = $basePath . '/mcp.php';
        $paths[$prefix . $endpoint] = $origin . $endpoint;
        $paths[$prefix . $endpoint . '?route=mcp'] = $origin . $endpoint . '?route=mcp';

        return $paths;
    }

    /**
     * Allowed RFC 8414 well-known paths derived from the issuer identifier.
     *
     * Only the path-matched URL is served so the returned issuer always equals
     * the identifier used to construct the well-known URL (RFC 8414 section 3.3).
     *
     * @return list<string>
     */
    public function authorizationServerWellKnownPaths(): array
    {
        $parts = $this->parts();
        if ($parts === null) {
            return [];
        }

        return [self::AUTHORIZATION_SERVER_WELL_KNOWN . $this->basePath($parts)];
    }

    /**
     * RFC 9728 section 2 protected resource metadata.
     *
     * Passing the requested well-known path selects the resource identifier
     * derived from that URL; an unknown path fails closed with an empty array.
     *
     * @return array<string, mixed>
     */
    public function protectedResourceMetadata(?string $wellKnownPath = null): array
    {
        $base = $this->issuer();
        if ($base === '') {
            return [];
        }

        if ($wellKnownPath === null) {
            $resource = $this->resource();
        } else {
            $resource = $this->protectedResourceWellKnownPaths()[$wellKnownPath] ?? '';
        }

        if ($resource === '') {
            return [];
        }

        $metadata = [
            'resource' => $resource,
            'authorization_servers' => [$base],
            'bearer_methods_supported' => ['header'],
        ];
        $scopes = $this->config->allowedScopes();
        if ($scopes !== []) {
            $metadata['scopes_supported'] = $scopes;
        }

        return $metadata;
    }

    /**
     * RFC 8414 section 2 authorization server metadata.
     *
     * Only implemented capabilities are advertised. Dynamic client
     * registration is a separate, currently disabled capability.
     *
     * @return array<string, mixed>
     */
    public function authorizationServerMetadata(): array
    {
        $base = $this->issuer();
        if ($base === '') {
            return [];
        }

        $metadata = [
            'issuer' => $base,
            'authorization_endpoint' => $base . '/mcp.php?route=authorize',
            'token_endpoint' => $base . '/mcp.php?route=token',
            'revocation_endpoint' => $base . '/mcp.php?route=revoke',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic'],
        ];
        $scopes = $this->config->allowedScopes();
        if ($scopes !== []) {
            $metadata['scopes_supported'] = $scopes;
        }

        return $metadata;
    }

    /**
     * RFC 9728 section 5.1 / RFC 6750 section 3 Bearer challenge for 401
     * responses. Empty when discovery URLs cannot be derived safely.
     */
    public function challengeHeader(): string
    {
        $url = $this->protectedResourceMetadataUrl();
        if ($url === '') {
            return '';
        }

        $challenge = 'Bearer resource_metadata=' . $this->quoted($url);
        // RFC 6750 section 3 scope charset; fail closed on malformed values.
        $scopes = array_values(array_filter(
            $this->config->allowedScopes(),
            static fn (string $scope): bool => preg_match('/^[!#-\[\]-~]+$/', $scope) === 1
        ));
        if ($scopes !== []) {
            $challenge .= ', scope="' . implode(' ', $scopes) . '"';
        }

        return $challenge;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parts(): ?array
    {
        $base = $this->issuer();
        if ($base === '') {
            return null;
        }

        $parts = parse_url($base);

        return is_array($parts) ? $parts : null;
    }

    /**
     * @param array<string, mixed> $parts
     */
    private function origin(array $parts): string
    {
        return strtolower((string) ($parts['scheme'] ?? 'https'))
            . '://' . strtolower((string) ($parts['host'] ?? ''))
            . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }

    /**
     * @param array<string, mixed> $parts
     */
    private function basePath(array $parts): string
    {
        $path = (string) ($parts['path'] ?? '');

        return $path === '/' ? '' : rtrim($path, '/');
    }

    private function quoted(string $value): string
    {
        return '"' . addcslashes($value, "\\\"") . '"';
    }
}
