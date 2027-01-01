<?php

declare(strict_types=1);

namespace RoundcubeMcp\Contacts;

/**
 * Narrow read-only boundary for additional native Roundcube address books
 * (issue #79). Writes remain confined to the personal address book.
 */
interface AddressBookBackend
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listBooks(): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listContacts(string $bookId, int $limit, int $offset): array;

    /**
     * @return list<array<string, mixed>>
     */
    /**
     * @param string|array<int, string>|null $bookId
     * @return list<array<string, mixed>>
     */
    public function searchContacts(string $query, string|array|null $bookId, int $limit, int $offset): array;
}
