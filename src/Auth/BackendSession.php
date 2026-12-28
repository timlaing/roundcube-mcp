<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RuntimeException;

/**
 * Establishes an explicitly authorized backend connection for an MCP request.
 *
 * Never uses a browser session cookie or scrapes a webmail password. Uses only
 * the per-mailbox backend credential enrolled through the authenticated
 * Roundcube settings flow, and binds it to the immutable Roundcube user ID.
 */
final class BackendSession
{
    public function __construct(
        private readonly Credentials $credentials,
    ) {
    }

    /**
     * Authenticate the native Roundcube storage/SMTP context for a user.
     *
     * @throws RuntimeException with a sanitized reauthorization message.
     */
    public function authenticate(\rcmail $rcmail, string $userId): void
    {
        if ($userId === '') {
            throw new RuntimeException('Backend reauthorization required.');
        }

        $record = $this->credentials->retrieve($userId);
        if ($record === null || $record['backend_user'] === '' || $record['secret'] === '') {
            throw new RuntimeException('Backend reauthorization required.');
        }

        if ($rcmail->login($record['backend_user'], $record['secret'], '') !== true) {
            throw new RuntimeException('Backend reauthorization required.');
        }
    }
}
