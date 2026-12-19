<?php

declare(strict_types=1);

namespace RoundcubeMcp\Storage;

use RuntimeException;

/**
 * Persistence boundary over the existing Roundcube database connection.
 *
 * Scaffold placeholder for roadmap R04; migrations land with their owning
 * issues and use parameterized queries only.
 */
final class Repository
{
    /**
     * @throws RuntimeException Always, until R04 implements persistence.
     */
    public function get(): never
    {
        throw new RuntimeException('Not implemented: persistence arrives in roadmap R04.');
    }
}
