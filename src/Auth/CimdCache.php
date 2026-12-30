<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

/**
 * Cross-request cache for validated Client ID Metadata Document client entities.
 */
interface CimdCache
{
    /**
     * @return array<string, mixed>|null Validated client entity fields, or null on miss.
     */
    public function get(string $key): ?array;

    /**
     * @param array<string, mixed> $entity Validated client entity fields.
     */
    public function set(string $key, array $entity, int $ttl): void;
}
