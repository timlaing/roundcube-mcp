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
final class Config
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
        return $this->bool('read_only', true);
    }

    public function allowSend(): bool
    {
        return $this->bool('allow_send', false);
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
     * Required HTTPS base URL for OAuth. Empty means "not configured".
     */
    public function publicBaseUrl(): string
    {
        $value = ($this->get)(self::PREFIX . 'public_base_url');

        if (!is_string($value)) {
            return '';
        }

        $value = rtrim(trim($value), '/');

        if ($value === '' || !str_starts_with($value, 'https://')) {
            return '';
        }

        return $value;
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
