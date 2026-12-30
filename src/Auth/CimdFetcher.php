<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

/**
 * Fetches an OAuth Client ID Metadata Document from a public HTTPS URL.
 *
 * Implementations must fail closed and never follow redirects or fetch
 * auxiliary URLs (logo_uri, client_uri, jwks_uri).
 */
interface CimdFetcher
{
    /**
     * @return array{document: mixed, maxAge: int|null}|null
     *         Decoded JSON object and HTTP cache max-age in seconds, or null on failure.
     */
    public function fetch(string $url): ?array;
}
