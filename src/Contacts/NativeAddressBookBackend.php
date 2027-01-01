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
    public function listBooks(): array
    {
        return $this->sources();
    }

    public function listContacts(string $bookId, int $limit, int $offset): array
    {
        $book = $this->book($bookId);
        $rows = $this->fetchRecords($book, null);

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
        $books = [];
        if (is_array($bookId)) {
            $books = $bookId;
        } elseif (is_string($bookId) && $bookId !== '') {
            $books = [$bookId];
        } else {
            foreach ($this->sources() as $source) {
                $books[] = (string) $source['id'];
            }
        }

        $combined = [];
        $remainingOffset = max(0, $offset);
        $remainingLimit = max(1, $limit);
        foreach ($books as $id) {
            if (!$this->bookKnown($id)) {
                continue;
            }
            $book = $this->book($id);
            $rows = $this->fetchRecords($book, $query);
            $matches = [];
            foreach ($rows as $row) {
                $contact = $this->normalize($row, $id);
                if ($contact !== null && $this->matches($contact, $query)) {
                    $matches[] = $contact;
                }
            }

            if ($remainingOffset >= count($matches)) {
                $remainingOffset -= count($matches);
                continue;
            }
            $slice = array_slice($matches, $remainingOffset);
            $remainingOffset = 0;
            if (count($slice) > $remainingLimit) {
                $slice = array_slice($slice, 0, $remainingLimit);
            }
            $combined = array_merge($combined, $slice);
            $remainingLimit -= count($slice);
            if ($remainingLimit <= 0) {
                break;
            }
        }

        return array_slice($combined, 0, $limit);
    }

    /**
     * @return list<array{id: string, name: string, readonly: bool}>
     */
    private function sources(): array
    {
        $rcmail = \rcmail::get_instance();
        $raw = $rcmail->get_address_sources(false, true);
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
                || in_array($id, ['0', '1', '2'], true)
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
        foreach ($this->sources() as $source) {
            if ((string) $source['id'] === $id) {
                return true;
            }
        }

        return false;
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
    private function fetchRecords(\rcube_addressbook $book, ?string $query): array
    {
        $rows = [];
        if (method_exists($book, 'set_pagesize') && method_exists($book, 'set_page')) {
            $pageSize = 100;
            $book->set_pagesize($pageSize);
            $page = 1;
            while (true) {
                $book->set_page($page);
                $result = $query === null
                    ? $book->list_records()
                    : $book->search(['name', 'email'], $query);
                $pageRows = $this->drain($result);
                if ($pageRows === []) {
                    break;
                }
                $rows = array_merge($rows, $pageRows);
                if (count($pageRows) < $pageSize) {
                    break;
                }
                $page++;
                if (count($rows) >= 10000) {
                    break;
                }
            }

            return $rows;
        }

        $result = $query === null
            ? $book->list_records()
            : $book->search(['name', 'email'], $query);

        return $this->drain($result);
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
     * @param array<string, mixed> $contact
     */
    private function matches(array $contact, string $query): bool
    {
        $needle = mb_strtolower(trim($query));

        return $needle !== '' && (
            str_contains(mb_strtolower((string) $contact['name']), $needle)
            || str_contains(mb_strtolower((string) $contact['email']), $needle)
        );
    }
}
