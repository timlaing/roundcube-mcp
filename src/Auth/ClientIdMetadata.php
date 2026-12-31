<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use League\Uri\Exceptions\SyntaxError;
use League\Uri\Uri;
use RoundcubeMcp\Auth\Entities\Client;
use RoundcubeMcp\Config;

/**
 * Resolves and validates OAuth Client ID Metadata Documents (issue #57).
 *
 * Only public PKCE clients are supported in v1. Resolution is gated by
 * Config::allowCimd(); any invalid or unreachable document fails closed.
 */
final class ClientIdMetadata
{
    private const MAX_REDIRECT_URIS = 5;
    private const ALLOWED_GRANT_TYPES = ['authorization_code', 'refresh_token'];

    public function __construct(
        private readonly Config $config,
        private readonly CimdFetcher $fetcher,
        private readonly CimdCache $cache,
    ) {
    }

    public function resolve(string $clientId): ?Client
    {
        if (!$this->config->allowCimd() || !HttpCimdFetcher::isValidMetadataUrl($clientId)) {
            return null;
        }

        $ttl = $this->config->cimdCacheTtl();
        $cacheKey = hash('sha256', $clientId);
        $cached = $ttl > 0 ? $this->cache->get($cacheKey) : null;
        if (is_array($cached) && ($cached['identifier'] ?? null) === $clientId) {
            return $this->clientFromEntity($cached);
        }

        $entity = $this->fetchAndValidate($clientId, $cacheKey, $ttl);

        return $entity === null ? null : $this->clientFromEntity($entity);
    }

    /**
     * @return array{identifier: string, name: string, redirectUris: list<string>, grantTypes: list<string>}|null
     */
    private function fetchAndValidate(string $clientId, string $cacheKey, int $ttl): ?array
    {
        $fetched = $this->fetcher->fetch($clientId);
        if ($fetched === null || !is_array($fetched['document'] ?? null)) {
            return null;
        }

        /** @var array<string, mixed> $document */
        $document = $fetched['document'];
        $entity = $this->validate($clientId, $document);
        if ($entity === null) {
            return null;
        }

        $effectiveTtl = min($ttl, $fetched['maxAge'] ?? PHP_INT_MAX);
        if ($effectiveTtl > 0) {
            $this->cache->set($cacheKey, $entity, $effectiveTtl);
        }

        return $entity;
    }

    /**
     * @param array<string, mixed> $document
     * @return array{identifier: string, name: string, redirectUris: list<string>, grantTypes: list<string>}|null
     */
    private function validate(string $clientId, array $document): ?array
    {
        $name = self::validatedName($document);
        if (($document['client_id'] ?? null) !== $clientId || $name === null) {
            return null;
        }

        $redirectUris = self::validatedRedirectUris($document['redirect_uris'] ?? null);
        $grantTypes = self::validatedGrantTypes($document['grant_types'] ?? null);
        if (
            $redirectUris === null || $grantTypes === null
            || ($document['response_types'] ?? null) !== ['code']
            || ($document['token_endpoint_auth_method'] ?? null) !== 'none'
        ) {
            return null;
        }

        return [
            'identifier' => $clientId,
            'name' => $name,
            'redirectUris' => $redirectUris,
            'grantTypes' => $grantTypes,
        ];
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function validatedName(array $document): ?string
    {
        $name = $document['client_name'] ?? null;
        if (
            !is_string($name) || trim($name) === '' || strlen($name) > 255
            || preg_match('/[\x00-\x1f\x7f]/', $name) === 1
        ) {
            return null;
        }

        return trim($name);
    }

    /**
     * @return list<string>|null
     */
    private static function validatedRedirectUris(mixed $uris): ?array
    {
        if (
            !is_array($uris) || !array_is_list($uris)
            || $uris === [] || count($uris) > self::MAX_REDIRECT_URIS
        ) {
            return null;
        }

        $valid = [];
        foreach ($uris as $uri) {
            if (!is_string($uri) || !self::isValidRedirectUri($uri)) {
                return null;
            }
            $valid[] = $uri;
        }

        return $valid;
    }

    /**
     * @return list<string>|null
     */
    private static function validatedGrantTypes(mixed $grants): ?array
    {
        if (
            !is_array($grants) || !array_is_list($grants) || $grants === []
            || !in_array('authorization_code', $grants, true)
        ) {
            return null;
        }

        foreach ($grants as $grantType) {
            if (!is_string($grantType) || !in_array($grantType, self::ALLOWED_GRANT_TYPES, true)) {
                return null;
            }
        }

        return $grants;
    }

    private static function isValidRedirectUri(string $uri): bool
    {
        if (preg_match('/[\x00-\x20\x7f*]/', $uri) === 1) {
            return false;
        }

        try {
            $parsed = Uri::new($uri);
        } catch (SyntaxError) {
            return false;
        }

        return self::isValidParsedRedirect($parsed);
    }

    private static function isValidParsedRedirect(Uri $parsed): bool
    {
        $port = $parsed->getPort();
        $clean = $parsed->getFragment() === null && $parsed->getUserInfo() === null
            && ($port === null || ($port >= 1 && $port <= 65535));

        $scheme = strtolower($parsed->getScheme() ?? '');
        $host = strtolower($parsed->getHost() ?? '');

        // RFC 8252 §7.3 loopback redirect with any port, plus localhost used by
        // common CIMD clients (e.g. OpenCode's metadata document).
        return $clean
            && (($scheme === 'https' && $host !== '')
                || ($scheme === 'http' && in_array($host, ['127.0.0.1', '[::1]', 'localhost'], true)));
    }

    /**
     * @param array<string, mixed> $entity
     */
    private function clientFromEntity(array $entity): ?Client
    {
        $identifier = $entity['identifier'] ?? null;
        $name = $entity['name'] ?? null;
        $redirectUris = $entity['redirectUris'] ?? null;
        $grantTypes = $entity['grantTypes'] ?? null;
        if (
            !is_string($identifier) || $identifier === ''
            || !is_string($name)
            || !is_array($redirectUris) || !array_is_list($redirectUris)
            || !is_array($grantTypes) || !array_is_list($grantTypes)
        ) {
            return null;
        }

        $client = new Client();
        $client->setIdentifier($identifier);
        $client->setNameValue($name);
        $client->setRedirectUriValue(array_map('strval', $redirectUris));
        $client->setGrantTypes(array_map('strval', $grantTypes));
        $client->setConfidential(false);

        return $client;
    }
}
