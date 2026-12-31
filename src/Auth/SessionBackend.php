<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

/**
 * Extracts the authenticated Roundcube session's backend credentials at
 * OAuth consent time (issue: OAuth-based backend authorisation).
 *
 * Roundcube stores the login password encrypted with its des_key in
 * $_SESSION['password'] alongside storage_host, storage_port and storage_ssl.
 * Consent in the browser therefore gives this plugin everything needed to
 * connect to the same backend (host, port, TLS) without a second enrollment.
 */
final class SessionBackend
{
    /**
     * @return array{backend_user: string, secret: string, host: string}|null
     */
    public static function fromRcmail(\rcmail $rcmail): ?array
    {
        $userId = isset($rcmail->user->ID) ? (string) $rcmail->user->ID : '';
        $backendUser = self::sessionString('username');
        $host = self::sessionString('storage_host');
        $encrypted = self::sessionString('password');
        $secret = $encrypted === '' ? false : $rcmail->decrypt($encrypted);
        $hostSpec = $host === '' ? '' : self::hostSpec($host);

        if (
            $userId === '' || $backendUser === '' || $hostSpec === ''
            || !is_string($secret) || $secret === ''
        ) {
            return null;
        }

        return ['backend_user' => $backendUser, 'secret' => $secret, 'host' => $hostSpec];
    }

    private static function sessionString(string $key): string
    {
        $value = $_SESSION[$key] ?? null;

        return is_string($value) ? trim($value) : '';
    }

    private static function hostSpec(string $host): string
    {
        // rcmail::login() parses host[:port] with parse_host_uri(), so a full
        // scheme://host:port string restores the exact backend selection.
        if (str_contains($host, '://')) {
            return $host;
        }

        $ssl = $_SESSION['storage_ssl'] ?? false;
        $scheme = is_string($ssl) && $ssl !== '' ? $ssl . '://' : '';
        $port = isset($_SESSION['storage_port']) && is_numeric($_SESSION['storage_port'])
            ? (int) $_SESSION['storage_port']
            : 0;

        return $scheme . $host . ($port > 0 ? ':' . $port : '');
    }
}
