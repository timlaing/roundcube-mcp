<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use JsonException;

/**
 * Restricted file cache for validated CIMD client entities.
 *
 * Uses hashed filenames in a 0700 directory with 0600 files; never caches
 * errors or invalid documents. Unusable or unsafe directories fail closed by
 * disabling caching rather than weakening permissions.
 */
final class FileCimdCache implements CimdCache
{
    public function __construct(private readonly string $directory)
    {
    }

    public function get(string $key): ?array
    {
        $file = $this->path($key);
        if (!$this->isSafeDirectory() || !is_file($file) || is_link($file) || !is_readable($file)) {
            return null;
        }

        $payload = $this->readPayload($file);

        return $payload === null ? null : $payload['entity'];
    }

    public function set(string $key, array $entity, int $ttl): void
    {
        if ($ttl <= 0 || !$this->ensureDirectory()) {
            return;
        }

        try {
            $payload = json_encode(
                ['expires' => time() + $ttl, 'entity' => $entity],
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            return;
        }

        $file = $this->path($key);
        $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($temp, $payload, LOCK_EX) === false) {
            return;
        }

        @chmod($temp, 0600);
        if (!@rename($temp, $file)) {
            @unlink($temp);
        }
    }

    /**
     * @return array{expires: int, entity: array<string, mixed>}|null
     */
    private function readPayload(string $file): ?array
    {
        $payload = $this->decodePayload($file);
        if ($payload === null) {
            return null;
        }

        if ($payload['expires'] <= time()) {
            @unlink($file);

            return null;
        }

        return $payload;
    }

    /**
     * @return array{expires: int, entity: array<string, mixed>}|null
     */
    private function decodePayload(string $file): ?array
    {
        $raw = @file_get_contents($file);
        if (!is_string($raw)) {
            return null;
        }

        try {
            $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $payload = null;
        }

        if (!self::isValidPayload($payload)) {
            @unlink($file);

            return null;
        }

        /** @var array{expires: int, entity: array<string, mixed>} $payload */
        return $payload;
    }

    private static function isValidPayload(mixed $payload): bool
    {
        return is_array($payload) && !isset($payload[0])
            && isset($payload['expires']) && is_int($payload['expires'])
            && isset($payload['entity']) && is_array($payload['entity']);
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.json';
    }

    private function isSafeDirectory(): bool
    {
        clearstatcache(true, $this->directory);
        if (is_link($this->directory) || !is_dir($this->directory) || !function_exists('posix_geteuid')) {
            return false;
        }

        $mode = @fileperms($this->directory);

        return $mode !== false && ($mode & 0777) === 0700
            && @fileowner($this->directory) === posix_geteuid();
    }

    private function ensureDirectory(): bool
    {
        return $this->isSafeDirectory()
            ? is_writable($this->directory)
            : $this->createSafeDirectory();
    }

    private function createSafeDirectory(): bool
    {
        if (file_exists($this->directory) || is_link($this->directory)) {
            return false;
        }
        if (!@mkdir($this->directory, 0700, true) || !@chmod($this->directory, 0700)) {
            return false;
        }

        return $this->isSafeDirectory();
    }
}
