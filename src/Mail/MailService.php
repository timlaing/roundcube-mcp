<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RoundcubeMcp\Auth\GrantPolicy;

/**
 * Read-only mailbox operations through native Roundcube APIs (roadmap R07).
 *
 * Enforces folder policy before every backend call and never marks messages
 * as Seen.
 */
final class MailService
{
    public function __construct(
        private readonly MailBackend $backend,
        private readonly GrantPolicy $policy,
    ) {
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function listMessages(
        string $folderId,
        array $allowed,
        array $hidden,
        int $limit = 25,
        int $offset = 0,
        ?bool $unread = null
    ): array {
        if (!$this->policy->folderAllowed($folderId, $allowed, $hidden)) {
            return [];
        }

        return $this->backend->listMessages($folderId, $limit, $offset, $unread);
    }

    /**
     * Search only explicitly permitted folders; hidden folders are dropped
     * before calling the backend so no existence/count leak is possible.
     *
     * @param list<string> $folders
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @param array<string, mixed> $criteria
     * @return list<array<string, mixed>>
     */
    public function searchMessages(
        array $folders,
        array $criteria,
        array $allowed,
        array $hidden,
        int $limit = 25,
        int $offset = 0
    ): array {
        $permitted = [];
        foreach ($folders as $folderId) {
            if ($this->policy->folderAllowed($folderId, $allowed, $hidden)) {
                $permitted[] = $folderId;
            }
        }

        if ($permitted === []) {
            return [];
        }

        return $this->backend->searchMessages($permitted, $criteria, $limit, $offset);
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array<string, mixed>|null
     */
    public function getMessage(string $messageId, array $allowed, array $hidden): ?array
    {
        $folderId = $this->folderFromId($messageId);
        if ($folderId === null || !$this->policy->folderAllowed($folderId, $allowed, $hidden)) {
            return null;
        }

        return $this->backend->getMessage($messageId);
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function getThread(string $messageId, array $allowed, array $hidden, int $limit = 25): array
    {
        $folderId = $this->folderFromId($messageId);
        if ($folderId === null || !$this->policy->folderAllowed($folderId, $allowed, $hidden)) {
            return [];
        }

        $messages = $this->backend->getThread($messageId, $limit);
        $out = [];
        foreach ($messages as $message) {
            $mid = isset($message['id']) && is_string($message['id']) ? $message['id'] : '';
            $mf = $this->folderFromId($mid);
            if ($mf !== null && $this->policy->folderAllowed($mf, $allowed, $hidden)) {
                $out[] = $message;
            }
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listIdentities(): array
    {
        return $this->backend->listIdentities();
    }

    /**
     * Opaque message id format: base64url(folder) . ":" . uidvalidity . ":" . uid.
     */
    private function folderFromId(string $messageId): ?string
    {
        $parts = explode(':', $messageId);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '' || $parts[2] === '') {
            return null;
        }

        $folder = base64_decode(strtr($parts[0], '-_', '+/'), true);

        return is_string($folder) && $folder !== '' ? $folder : null;
    }
}
