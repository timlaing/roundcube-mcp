<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Support;

use RoundcubeMcp\Auth\CimdFetcher;

/**
 * In-memory CIMD fetcher double; never performs network I/O.
 */
final class FakeCimdFetcher implements CimdFetcher
{
    /** @var array<string, array{document: array<string, mixed>, maxAge: int|null}> */
    private array $responses = [];
    public int $calls = 0;

    /**
     * @param array<string, mixed> $document
     */
    public function add(string $url, array $document, ?int $maxAge = null): void
    {
        $this->responses[$url] = ['document' => $document, 'maxAge' => $maxAge];
    }

    public function fetch(string $url): ?array
    {
        $this->calls++;

        return $this->responses[$url] ?? null;
    }
}
