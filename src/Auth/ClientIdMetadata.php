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

        $cacheKey = hash('sha256', $clientId);
        $cached = $this->cache->get($cacheKey);
        if (is_array($cached) && ($cached['identifier'] ?? null) === $clientId) {
            return $this->clientFromEntity($cached);
        }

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

        $ttl = $this->config->cimdCacheTtl();
        $maxAge = $fetched['maxAge'] ?? null;
        if (is_int($maxAge)) {
            $ttl = min($ttl, $maxAge);
        }
        if ($ttl > 0) {
            $this->cache->set($cacheKey, $entity, $ttl);
        }

        return $this->clientFromEntity($entity);
    }

    /**
     * @param array<string, mixed> $document
     * @return array{identifier: string, name: string, redirectUris: list<string>, grantTypes: list<string>}|null
     */
    private function validate(string $clientId, array $document): ?array
    {
        if (($document['client_id'] ?? null) !== $clientId) {
            return null;
        }

        $name = $document['client_name'] ?? null;
        if (
            !is_string($name) || trim($name) === '' || strlen($name) > 255
            || preg_match('/[\x00-\x1f\x7f]/', $name) === 1
        ) {
            return null;
        }
        $name = trim($name);

        $redirectUris = $document['redirect_uris'] ?? null;
        if (
            !is_array($redirectUris) || !array_is_list($redirectUris)
            || $redirectUris === [] || count($redirectUris) > self::MAX_REDIRECT_URIS
        ) {
            return null;
        }

        $validRedirects = [];
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !self::isValidRedirectUri($uri)) {
                return null;
            }
            $validRedirects[] = $uri;
        }

        $grantTypes = $document['grant_types'] ?? null;
        if (
            !is_array($grantTypes) || !array_is_list($grantTypes) || $grantTypes === []
            || !in_array('authorization_code', $grantTypes, true)
        ) {
            return null;
        }
        foreach ($grantTypes as $grantType) {
            if (!is_string($grantType) || !in_array($grantType, self::ALLOWED_GRANT_TYPES, true)) {
                return null;
            }
        }

        if (($document['response_types'] ?? null) !== ['code']) {
            return null;
        }
        if (($document['token_endpoint_auth_method'] ?? null) !== 'none') {
            return null;
        }

        return [
            'identifier' => $clientId,
            'name' => $name,
            'redirectUris' => $validRedirects,
            'grantTypes' => $grantTypes,
        ];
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

        $scheme = strtolower($parsed->getScheme() ?? '');
        $host = strtolower($parsed->getHost() ?? '');
        $port = $parsed->getPort();
        if ($parsed->getFragment() !== null || $parsed->getUserInfo() !== null) {
            return false;
        }
        if ($port !== null && ($port < 1 || $port > 65535)) {
            return false;
        }

        if ($scheme === 'https' && $host !== '') {
            return true;
        }

        // RFC 8252 §7.3 loopback redirect with any port.
        return $scheme === 'http' && in_array($host, ['127.0.0.1', '[::1]'], true);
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
