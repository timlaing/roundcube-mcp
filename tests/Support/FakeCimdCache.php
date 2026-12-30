<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Support;

use RoundcubeMcp\Auth\CimdCache;

/**
 * In-memory CIMD cache double.
 */
final class FakeCimdCache implements CimdCache
{
    /** @var array<string, array<string, mixed>> */
    public array $entries = [];

    public function get(string $key): ?array
    {
        return $this->entries[$key] ?? null;
    }

    public function set(string $key, array $entity, int $ttl): void
    {
        $this->entries[$key] = $entity;
    }
}
