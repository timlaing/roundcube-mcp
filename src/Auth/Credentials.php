<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RuntimeException;

/**
 * Encrypted backend credential storage and retrieval.
 *
 * Scaffold placeholder for roadmap R05. No cleartext credential may ever be
 * logged or persisted.
 */
final class Credentials
{
    /**
     * @throws RuntimeException Always, until R05 implements credentials.
     */
    public function decrypt(): never
    {
        throw new RuntimeException('Not implemented: credential handling arrives in roadmap R05.');
    }
}
