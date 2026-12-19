<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RuntimeException;

/**
 * Read-only mailbox operations through native Roundcube APIs.
 *
 * Scaffold placeholder for roadmap R07.
 */
final class MailService
{
    /**
     * @throws RuntimeException Always, until R07 implements mail reads.
     */
    public function listMessages(): never
    {
        throw new RuntimeException('Not implemented: mailbox reads arrive in roadmap R07.');
    }
}
