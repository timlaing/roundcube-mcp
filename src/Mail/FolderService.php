<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RoundcubeMcp\Auth\GrantPolicy;

/**
 * Folder listing and status with grant and hidden-folder policy (roadmap R07).
 *
 * All folder names are filtered before any backend operation or response, so
 * excluded folder names, existence and counts never leak.
 */
final class FolderService
{
    public function __construct(
        private readonly MailBackend $backend,
        private readonly GrantPolicy $policy,
    ) {
    }

    /**
     * @param list<string> $allowed Allowed folder ids.
     * @param list<string> $hidden  Hidden/excluded folder ids (take precedence).
     * @return list<array{id: string, name: string, role: string}>
     */
    public function listFolders(array $allowed, array $hidden, int $limit = 100): array
    {
        $limit = max(1, min(100, $limit));
        $out = [];

        foreach ($this->backend->listFolders() as $folder) {
            if (!$this->policy->folderAllowed($folder['id'], $allowed, $hidden)) {
                continue;
            }
            $out[] = [
                'id' => $folder['id'],
                'name' => $folder['name'],
                'role' => $folder['role'],
            ];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array{messages: int, unread: int}|null Null when folder is not permitted.
     */
    public function getFolderStatus(
        string $folderId,
        array $allowed,
        array $hidden
    ): ?array {
        if (!$this->policy->folderAllowed($folderId, $allowed, $hidden)) {
            return null;
        }

        return $this->backend->getFolderStatus($folderId);
    }
}
