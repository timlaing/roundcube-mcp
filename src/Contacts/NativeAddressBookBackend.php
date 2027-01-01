<?php

declare(strict_types=1);

namespace RoundcubeMcp\Contacts;

use RoundcubeMcp\Exception\PluginException;

/**
 * Native Roundcube address-book directory adapter (issue #79).
 *
 * Queries only non-hidden, non-system sources returned by
 * rcmail::get_address_sources() for the authenticated user. Never falls back
 * to another user's store and never returns owner/user identifiers.
 */
final class NativeAddressBookBackend implements AddressBookBackend
{
    private const PAGE_SIZE = 100;
    private const MAX_RECORDS = 10000;
    private const BUILT_IN_IDS = ['0', '1', '2'];

    public function listBooks(): array
    {
        return $this->sources();
    }

    public function listContacts(string $bookId, int $limit, int $offset): array
    {
        $rows = $this->fetchRecords($this->book($bookId), null, $offset + $limit);
        $normalized = [];
        foreach ($rows as $row) {
            $contact = $this->normalize($row, $bookId);
            if ($contact !== null) {
                $normalized[] = $contact;
            }
        }

        return array_slice($normalized, $offset, $limit);
    }

    /**
     * @param string|array<int, string>|null $bookId
     * @return list<array<string, mixed>>
     */
    public function searchContacts(string $query, string|array|null $bookId, int $limit, int $offset): array
    {
        $combined = [];
        $remainingOffset = max(0, $offset);
        $remainingLimit = max(1, $limit);
        foreach ($this->searchableBooks($bookId) as $id) {
            $matches = $this->bookMatches($id, $query);
            $count = count($matches);
            if ($remainingOffset >= $count) {
                $remainingOffset -= $count;
                continue;
            }
            $slice = array_slice($matches, $remainingOffset, $remainingLimit);
            $remainingOffset = 0;
            $combined = array_merge($combined, $slice);
            $remainingLimit -= count($slice);
            if ($remainingLimit <= 0) {
                break;
            }
        }

        return array_slice($combined, 0, $limit);
    }

    /**
     * @param string|array<int, string>|null $bookId
     * @return array<int, string>
     */
    private function searchableBooks(string|array|null $bookId): array
    {
        if (is_array($bookId)) {
            return $bookId;
        }
        if (is_string($bookId) && $bookId !== '') {
            return [$bookId];
        }

        return array_column($this->sources(), 'id');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bookMatches(string $id, string $query): array
    {
        if (!$this->bookKnown($id)) {
            return [];
        }
        $rows = $this->fetchRecords($this->book($id), $query, self::MAX_RECORDS);
        $matches = [];
        foreach ($rows as $row) {
            if ($this->matches($row, $query)) {
                $contact = $this->normalize($row, $id);
                if ($contact !== null) {
                    $matches[] = $contact;
                }
            }
        }

        return $matches;
    }

    /**
     * @return list<array{id: string, name: string, readonly: bool}>
     */
    private function sources(): array
    {
        $raw = \rcmail::get_instance()->get_address_sources(false, true);
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $key => $source) {
            if (!is_array($source) || !empty($source['hidden'])) {
                continue;
            }
            $id = array_key_exists('id', $source) ? (string) $source['id'] : (string) $key;
            // Exclude Roundcube's built-in personal and collected-address sources.
            if (
                $id === ''
                || str_starts_with($id, '-')
                || $id === 'sql'
                || in_array($id, self::BUILT_IN_IDS, true)
            ) {
                continue;
            }
            $name = isset($source['name']) && is_string($source['name']) ? trim(strip_tags($source['name'])) : '';
            $out[] = [
                'id' => mb_substr($id, 0, 255),
                'name' => mb_substr($name, 0, 255),
                'readonly' => (bool) ($source['readonly'] ?? false),
            ];
        }

        return $out;
    }

    private function bookKnown(string $id): bool
    {
        return in_array($id, array_column($this->sources(), 'id'), true);
    }

    private function book(string $bookId): \rcube_addressbook
    {
        $known = array_column($this->sources(), 'id');
        if (!in_array($bookId, $known, true)) {
            throw new PluginException('Address book is unavailable.');
        }

        $book = \rcmail::get_instance()->get_address_book($bookId, false, false);
        if (!$book instanceof \rcube_addressbook) {
            throw new PluginException('Address book is unavailable.');
        }

        return $book;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchRecords(\rcube_addressbook $book, ?string $query, int $max): array
    {
        $paged = method_exists($book, 'set_pagesize') && method_exists($book, 'set_page');
        if ($paged) {
            $book->set_pagesize(self::PAGE_SIZE);
        }
        $rows = [];
        $page = 1;
        while (true) {
            if ($paged) {
                $book->set_page($page);
            }
            $result = $query === null
                ? $book->list_records()
                : $book->search(['name', 'email'], $query);
            $part = $this->drain($result);
            $rows = array_merge($rows, $part);
            if (!$paged || count($part) < self::PAGE_SIZE || count($rows) >= min($max, self::MAX_RECORDS)) {
                break;
            }
            $page++;
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function drain(\rcube_addressbook_results|\rcube_result_set $result): array
    {
        $rows = [];
        while (true) {
            $row = $result->next();
            if (!is_array($row)) {
                break;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function normalize(array $row, string $bookId): ?array
    {
        $id = (string) ($row['ID'] ?? '');
        if ($id === '') {
            return null;
        }

        $name = $row['name'] ?? '';
        $email = $row['email:home'] ?? $row['email'] ?? '';
        if (is_array($email)) {
            $email = $email[0] ?? '';
        }
        $phone = $row['phone:home'] ?? $row['phone'] ?? '';
        if (is_array($phone)) {
            $phone = $phone[0] ?? '';
        }

        return [
            'id' => mb_substr($id, 0, 255),
            'book_id' => $bookId,
            'name' => is_string($name) ? mb_substr(trim(strip_tags($name)), 0, 200) : '',
            'email' => is_string($email) ? mb_substr(trim($email), 0, 254) : '',
            'phone' => is_string($phone) ? mb_substr(trim($phone), 0, 50) : '',
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function matches(array $row, string $query): bool
    {
        $needle = mb_strtolower(trim($query));
        if ($needle === '') {
            return false;
        }
        $fields = [
            is_string($row['name'] ?? null) ? strip_tags($row['name']) : '',
            $row['email:home'] ?? $row['email'] ?? '',
            $row['email:work'] ?? '',
        ];
        foreach ($fields as $field) {
            foreach (is_array($field) ? $field : [$field] as $value) {
                if (is_string($value) && str_contains(mb_strtolower($value), $needle)) {
                    return true;
                }
            }
        }

        return false;
    }
}
