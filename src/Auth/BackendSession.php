<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RoundcubeMcp\Exception\ReauthorizationException;

/**
 * Establishes an explicitly authorized backend connection for an MCP request.
 *
 * Never uses a browser session cookie or scrapes a webmail password. Uses only
 * the per-mailbox backend credential enrolled through the authenticated
 * Roundcube settings flow, and binds it to the immutable Roundcube user ID.
 */
final class BackendSession
{
    private const REAUTH_MESSAGE = 'Backend reauthorization required.';

    public function __construct(
        private readonly Credentials $credentials,
    ) {
    }

    /**
     * Authenticate the native Roundcube storage/SMTP context for a user.
     *
     * @throws ReauthorizationException with a sanitized reauthorization message.
     */
    public function authenticate(\rcmail $rcmail, string $userId): void
    {
        if ($userId === '') {
            throw new ReauthorizationException(self::REAUTH_MESSAGE);
        }

        $record = $this->credentials->retrieve($userId);
        if ($record === null || $record['backend_user'] === '' || $record['secret'] === '') {
            throw new ReauthorizationException(self::REAUTH_MESSAGE);
        }

        if ($rcmail->login($record['backend_user'], $record['secret'], '') !== true) {
            throw new ReauthorizationException(self::REAUTH_MESSAGE);
        }
    }
}
