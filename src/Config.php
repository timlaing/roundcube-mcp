<?php

declare(strict_types=1);

namespace RoundcubeMcp;

use Closure;

/**
 * Validated plugin configuration with fail-closed reads.
 *
 * Values come from Roundcube's configuration (`roundcube_mcp_*` keys, usually
 * merged from the plugin's config.inc.php). Missing or malformed values fall
 * back to the safe default - never to a more permissive interpretation.
 */
final class Config // NOSONAR - single flat settings accessor for a small plugin
{
    public const PREFIX = 'roundcube_mcp_';

    /** @var Closure(string): mixed */
    private readonly Closure $get;

    /**
     * @param Closure(string): mixed $getter Returns a raw Roundcube config value by key.
     */
    public function __construct(Closure $getter)
    {
        $this->get = $getter;
    }

    /**
     * Build from a plain settings array (tests, CLI tooling).
     *
     * @param array<string, mixed> $settings Keyed by full name, e.g. roundcube_mcp_enabled.
     */
    public static function fromArray(array $settings): self
    {
        return new self(static fn (string $key): mixed => $settings[$key] ?? null);
    }

    public function enabled(): bool
    {
        return $this->bool('enabled', false);
    }

    public function readOnly(): bool
    {
        return $this->bool('read_only', false);
    }

    public function allowSend(): bool
    {
        return $this->bool('allow_send', true);
    }

    public function allowAttachments(): bool
    {
        return $this->bool('allow_attachments', false);
    }

    public function allowContacts(): bool
    {
        return $this->bool('allow_contacts', true);
    }

    /**
     * Native Calendar plugin tools; scoped separately from mail and contacts.
     */
    public function allowCalendar(): bool
    {
        return $this->bool('allow_calendar', true);
    }

    /**
     * Read-only directory lookup across additional native address books.
     */
    public function allowContactsDirectory(): bool
    {
        return $this->bool('allow_contacts_directory', true);
    }

    /**
     * Allow OAuth clients whose client_id is an HTTPS Client ID Metadata Document.
     */
    public function allowCimd(): bool
    {
        return $this->bool('allow_cimd', true);
    }

    /**
     * Upper bound for caching validated CIMD documents, in seconds.
     */
    public function cimdCacheTtl(): int
    {
        return $this->int('cimd_cache_ttl', 300, 0, 3600);
    }

    /**
     * Required HTTPS base URL for OAuth. Empty means "not configured".
     *
     * Only an HTTPS origin with an optional path is accepted; userinfo, query,
     * fragment and malformed hosts fail closed so discovery URLs stay safe.
     */
    public function publicBaseUrl(): string
    {
        $raw = ($this->get)(self::PREFIX . 'public_base_url');
        $value = is_string($raw) ? rtrim(trim($raw), '/') : '';
        $parts = $this->validBaseUrlParts($value);

        if ($parts === null) {
            return '';
        }

        // Canonicalise scheme and host so issuer and well-known comparisons
        // are code-point identical for clients (RFC 8414 / RFC 9728).
        return strtolower((string) ($parts['scheme'] ?? 'https')) . '://'
            . $this->canonicalHost((string) $parts['host'])
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . (string) ($parts['path'] ?? '');
    }

    /**
     * @return array<string, string|int>|null
     */
    private function validBaseUrlParts(string $value): ?array
    {
        $hasControlChars = preg_match('/[\x00-\x1F\x7F]/', $value) === 1;
        if ($value === '' || strncasecmp($value, 'https://', 8) !== 0 || $hasControlChars) {
            return null;
        }

        $parts = parse_url($value);
        if (!is_array($parts) || !$this->hasSafeBaseUrlParts($parts)) {
            return null;
        }

        return $parts;
    }

    /**
     * @param array<string, string|int> $parts
     */
    private function hasSafeBaseUrlParts(array $parts): bool
    {
        foreach (['user', 'pass', 'query', 'fragment'] as $forbidden) {
            if (isset($parts[$forbidden])) {
                return false;
            }
        }

        $host = (string) ($parts['host'] ?? '');
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $hostValid = filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        } else {
            $hostValid = $this->hasValidHostLabels($this->canonicalHost($host));
        }

        return $hostValid && (!isset($parts['port']) || $parts['port'] >= 1);
    }

    /**
     * Lowercase the host and strip at most one trailing root dot, so double
     * trailing dots fail closed while valid trailing-dot FQDNs still match.
     */
    private function canonicalHost(string $host): string
    {
        $host = strtolower($host);

        return str_ends_with($host, '.') ? substr($host, 0, -1) : $host;
    }

    /**
     * Allow trailing-dot FQDNs and legacy underscore hostnames while rejecting
     * empty labels and control/whitespace characters.
     */
    private function hasValidHostLabels(string $host): bool
    {
        if ($host === '') {
            return false;
        }

        foreach (explode('.', $host) as $label) {
            if (preg_match('/^\w(?:[\w-]*\w)?$/', $label) !== 1) {
                return false;
            }
        }

        return true;
    }

    public function sendLimitPerHour(): int
    {
        return $this->int('send_limit_per_hour', 10, 0, 1000);
    }

    public function pageSizeDefault(): int
    {
        return $this->int('page_size_default', 25, 1, 100);
    }

    public function pageSizeMax(): int
    {
        return $this->int('page_size_max', 100, 1, 1000);
    }

    public function maxRequestBytes(): int
    {
        return $this->int('max_request_bytes', 1048576, 1024, 104857600);
    }

    public function requestTimeoutSeconds(): int
    {
        return $this->int('request_timeout_seconds', 30, 1, 300);
    }

    /**
     * Path to the protected key file used to encrypt stored backend credentials.
     */
    public function credentialKeyFile(): string
    {
        $value = ($this->get)(self::PREFIX . 'credential_key_file');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Directory holding OAuth key material (outside web root).
     */
    public function oauthKeyDir(): string
    {
        $value = ($this->get)(self::PREFIX . 'oauth_key_dir');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return list<string>
     */
    public function allowedScopes(): array
    {
        return $this->stringList('allowed_scopes', [
            'mail.read', 'folders.read', 'mail.write', 'mail.send',
            'folders.write', 'contacts.read', 'contacts.write',
            'calendar.read', 'calendar.write', 'contacts.directory.read',
        ]);
    }

    /**
     * @return list<string>
     */
    public function hiddenFolders(): array
    {
        return $this->stringList('hidden_folders', []);
    }

    /**
     * Admin deny list for calendar identifiers (takes precedence over grants).
     *
     * @return list<string>
     */
    public function hiddenCalendars(): array
    {
        return $this->stringList('hidden_calendars', []);
    }

    /**
     * Admin deny list for address book identifiers (takes precedence over grants).
     *
     * @return list<string>
     */
    public function hiddenAddressBooks(): array
    {
        return $this->stringList('hidden_address_books', []);
    }

    /**
     * @return list<string>
     */
    public function defaultFolders(): array
    {
        return $this->stringList('default_folders', []);
    }

    /**
     * @return list<string>
     */
    public function textAttachmentTypes(): array
    {
        return $this->stringList('text_attachment_types', ['text/plain', 'text/csv']);
    }

    public function accessTokenTtl(): int
    {
        return $this->int('access_token_ttl', 900, 60, 86400);
    }

    public function refreshTokenTtl(): int
    {
        return $this->int('refresh_token_ttl', 2592000, 300, 31536000);
    }

    public function authorizationCodeTtl(): int
    {
        return $this->int('authorization_code_ttl', 120, 30, 600);
    }

    public function maxBatchMessages(): int
    {
        return $this->int('max_batch_messages', 25, 1, 100);
    }

    public function maxBodyBytes(): int
    {
        return $this->int('max_body_bytes', 262144, 1024, 10485760);
    }

    public function maxAttachmentBytes(): int
    {
        return $this->int('max_attachment_bytes', 5242880, 1024, 52428800);
    }

    public function maxAttachmentTextBytes(): int
    {
        return $this->int('max_attachment_text_bytes', 131072, 1024, 1048576);
    }

    public function auditRetentionDays(): int
    {
        return $this->int('audit_retention_days', 90, 1, 3650);
    }

    /**
     * @param list<string> $default
     * @return list<string>
     */
    private function stringList(string $key, array $default): array
    {
        $value = ($this->get)(self::PREFIX . $key);
        if (!is_array($value)) {
            return $default;
        }

        $out = [];
        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = trim($item);
            }
        }

        return $out;
    }

    /**
     * Explicit trusted-proxy allowlist. Empty means trust no forwarded headers.
     *
     * @return list<string>
     */
    public function trustedProxies(): array
    {
        $value = ($this->get)(self::PREFIX . 'trusted_proxies');

        if (!is_array($value)) {
            return [];
        }

        $proxies = [];
        foreach ($value as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $proxies[] = trim($entry);
            }
        }

        return $proxies;
    }

    /**
     * Plain string setting read with a fail-closed default.
     */
    public function stringValue(string $keySuffix, string $default): string
    {
        $value = ($this->get)(self::PREFIX . $keySuffix);

        return is_string($value) && trim($value) !== '' ? trim($value) : $default;
    }

    /**
     * Bounded integer setting read with a fail-closed default.
     */
    public function intValue(string $keySuffix, int $default, int $min, int $max): int
    {
        return $this->int($keySuffix, $default, $min, $max);
    }

    private function bool(string $key, bool $default): bool
    {
        $value = ($this->get)(self::PREFIX . $key);

        // Only real booleans are trusted; ambiguous values keep the default.
        return is_bool($value) ? $value : $default;
    }

    private function int(string $key, int $default, int $min, int $max): int
    {
        $value = ($this->get)(self::PREFIX . $key);

        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < $min || $value > $max) {
            return $default;
        }

        return $value;
    }
}
