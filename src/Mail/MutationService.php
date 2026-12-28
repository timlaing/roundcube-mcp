<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RoundcubeMcp\Auth\GrantPolicy;

/**
 * Per-message and folder management with scope, folder and batch enforcement
 * (roadmap R10). No expunge or permanent deletion.
 */
final class MutationService
{
    private const STANDARD_FLAGS = ['Seen', 'Unseen', 'Flagged', 'Answered', 'Deleted'];
    private const MAX_BATCH = 25;

    public function __construct(
        private readonly MutationBackend $backend,
        private readonly GrantPolicy $policy,
        private readonly int $maxBatch = self::MAX_BATCH,
    ) {
    }

    /**
     * @param list<string> $messageIds
     * @param list<string> $add
     * @param list<string> $remove
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array<string, bool>
     */
    public function setFlags(
        array $messageIds,
        array $add,
        array $remove,
        array $scopes,
        array $allowed,
        array $hidden
    ): array {
        if (!$this->policy->scopesGranted($scopes, ['mail.write'])) {
            return [];
        }

        $add = array_values(array_intersect($add, self::STANDARD_FLAGS));
        $remove = array_values(array_intersect($remove, self::STANDARD_FLAGS));
        if ($add === [] && $remove === []) {
            return [];
        }

        return $this->backend->setFlags($this->permittedIds($messageIds, $allowed, $hidden), $add, $remove);
    }

    /**
     * @param list<string> $messageIds
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array<string, bool>
     */
    public function moveMessages(
        array $messageIds,
        string $destination,
        array $scopes,
        array $allowed,
        array $hidden
    ): array {
        if (
            !$this->policy->scopesGranted($scopes, ['mail.write'])
            || !$this->policy->folderAllowed($destination, $allowed, $hidden)
        ) {
            return [];
        }

        return $this->backend->moveMessages(
            $this->permittedIds($messageIds, $allowed, $hidden),
            $destination
        );
    }

    /**
     * Move to configured, permitted Trash (no expunge).
     *
     * @param list<string> $messageIds
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array<string, bool>
     */
    public function trashMessages(
        array $messageIds,
        string $trashFolder,
        array $scopes,
        array $allowed,
        array $hidden
    ): array {
        return $this->moveMessages($messageIds, $trashFolder, $scopes, $allowed, $hidden);
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     */
    public function createFolder(string $parent, string $name, array $scopes, array $allowed, array $hidden): ?string
    {
        if (
            !$this->policy->scopesGranted($scopes, ['folders.write'])
            || $name === ''
            || ($parent !== '' && !$this->policy->folderAllowed($parent, $allowed, $hidden))
            || preg_match('/[\/\r\n]/', $name) === 1
        ) {
            return null;
        }

        return $this->backend->createFolder($parent, mb_substr($name, 0, 255));
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     */
    public function renameFolder(
        string $folderId,
        string $newName,
        array $scopes,
        array $allowed,
        array $hidden
    ): bool {
        if (
            !$this->policy->scopesGranted($scopes, ['folders.write'])
            || !$this->policy->folderAllowed($folderId, $allowed, $hidden)
            || $newName === ''
            || preg_match('/[\/\r\n]/', $newName) === 1
        ) {
            return false;
        }

        return $this->backend->renameFolder($folderId, mb_substr($newName, 0, 255));
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     */
    public function moveFolder(
        string $folderId,
        string $newParent,
        array $scopes,
        array $allowed,
        array $hidden
    ): bool {
        if (
            !$this->policy->scopesGranted($scopes, ['folders.write'])
            || !$this->policy->folderAllowed($folderId, $allowed, $hidden)
            || ($newParent !== '' && !$this->policy->folderAllowed($newParent, $allowed, $hidden))
        ) {
            return false;
        }

        return $this->backend->moveFolder($folderId, $newParent);
    }

    /**
     * @param list<string> $messageIds
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return list<string>
     */
    private function permittedIds(array $messageIds, array $allowed, array $hidden): array
    {
        $out = [];
        foreach (array_slice($messageIds, 0, max(1, min(self::MAX_BATCH, $this->maxBatch))) as $messageId) {
            $parts = explode(':', $messageId);
            if (count($parts) !== 3) {
                continue;
            }
            $folder = base64_decode(strtr($parts[0], '-_', '+/'), true);
            if (is_string($folder) && $this->policy->folderAllowed($folder, $allowed, $hidden)) {
                $out[] = $messageId;
            }
        }

        return $out;
    }
}
