<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

/**
 * Narrow boundary for message flags, moves and folder management (R10).
 *
 * Never performs permanent deletion or IMAP EXPUNGE.
 */
interface MutationBackend
{
    /**
     * @param list<string> $messageIds
     * @param list<string> $add
     * @param list<string> $remove
     * @return array<string, bool> Per-message outcomes.
     */
    public function setFlags(array $messageIds, array $add, array $remove): array;

    /**
     * @param list<string> $messageIds
     * @return array<string, bool> Per-message outcomes.
     */
    public function moveMessages(array $messageIds, string $destination): array;

    public function createFolder(string $parent, string $name): ?string;

    public function renameFolder(string $folderId, string $newName): bool;

    public function moveFolder(string $folderId, string $newParent): bool;
}
