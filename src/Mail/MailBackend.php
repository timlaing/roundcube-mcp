<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

/**
 * Narrow backend boundary for native Roundcube mail/IMAP operations.
 *
 * Kept small so unit tests can inject synthetic fixtures without a live
 * Roundcube installation, while the production adapter uses native APIs.
 */
interface MailBackend
{
    /**
     * @return list<array{id: string, name: string, role: string}>
     */
    public function listFolders(): array;

    /**
     * @return array{messages: int, unread: int}|null
     */
    public function getFolderStatus(string $folderId): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listMessages(string $folderId, int $limit, int $offset, ?bool $unread = null): array;

    /**
     * @param list<string>         $folders
     * @param array<string, mixed> $criteria
     * @return list<array<string, mixed>>
     */
    public function searchMessages(array $folders, array $criteria, int $limit, int $offset): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getMessage(string $messageId): ?array;

    /**
     * @return list<array<string, mixed>>
     */
    public function getThread(string $messageId, int $limit): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listIdentities(): array;
}
