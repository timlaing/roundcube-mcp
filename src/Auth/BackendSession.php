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
     * When a client ID is supplied, the per-(user, client) backend credential
     * derived from OAuth consent is used (including its original backend host);
     * otherwise the legacy per-user enrolled credential is used.
     *
     * @throws ReauthorizationException with a sanitized reauthorization message.
     */
    public function authenticate(\rcmail $rcmail, string $userId, ?string $clientId = null): void
    {
        if ($userId === '') {
            throw new ReauthorizationException(self::REAUTH_MESSAGE);
        }

        if ($clientId !== null && $clientId !== '') {
            $record = $this->credentials->retrieveForClient($userId, $clientId);
            $host = is_array($record) ? $record['host'] : '';
        } else {
            $record = $this->credentials->retrieve($userId);
            $host = '';
        }

        if (
            !is_array($record) || $record['backend_user'] === '' || $record['secret'] === ''
            || ($clientId !== null && $clientId !== '' && $host === '')
        ) {
            throw new ReauthorizationException(self::REAUTH_MESSAGE);
        }

        if ($rcmail->login($record['backend_user'], $record['secret'], $host) !== true) {
            throw new ReauthorizationException(self::REAUTH_MESSAGE);
        }
    }
}
