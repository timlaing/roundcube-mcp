<?php

declare(strict_types=1);

namespace RoundcubeMcp\Contacts;

/**
 * Narrow personal-address-book boundary for native Roundcube APIs (R11).
 *
 * Only the authenticated user's personal address book is exposed; global,
 * shared and directory stores are never queried.
 */
interface ContactBackend
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listContacts(int $limit, int $offset): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function searchContacts(string $query, int $limit, int $offset): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getContact(string $contactId): ?array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function saveContact(?string $contactId, array $data): ?array;

    public function deleteContact(string $contactId): bool;
}
