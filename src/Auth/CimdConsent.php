<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

/**
 * Helpers for displaying CIMD client identity on the consent screen (issue #57).
 *
 * There is no client identity allowlist in this iteration, so the hostname and
 * a first-time-host warning give users an explicit signal before approving.
 */
final class CimdConsent
{
    public static function isCimdClient(string $clientId): bool
    {
        return HttpCimdFetcher::isValidMetadataUrl($clientId);
    }

    /**
     * Hostname of a CIMD client_id, or empty string for non-CIMD clients.
     */
    public static function host(string $clientId): string
    {
        if (!self::isCimdClient($clientId)) {
            return '';
        }

        return strtolower((string) parse_url($clientId, PHP_URL_HOST));
    }

    /**
     * @param list<array<string, string>> $grants Existing grants for this user.
     */
    public static function isFirstTimeHost(string $clientId, array $grants): bool
    {
        $host = self::host($clientId);
        if ($host === '') {
            return false;
        }

        foreach ($grants as $grant) {
            if (self::host((string) ($grant['client_id'] ?? '')) === $host) {
                return false;
            }
        }

        return true;
    }
}
