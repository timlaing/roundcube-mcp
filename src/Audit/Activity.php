<?php

declare(strict_types=1);

namespace RoundcubeMcp\Audit;

use RuntimeException;

/**
 * Metadata-only activity recording and retention.
 *
 * Scaffold placeholder for roadmap R06. Audit rows must never contain
 * message bodies, subjects, addresses, attachments or tokens.
 */
final class Activity
{
    /**
     * @throws RuntimeException Always, until R06 implements activity storage.
     */
    public function record(): never
    {
        throw new RuntimeException('Not implemented: activity log arrives in roadmap R06.');
    }
}
