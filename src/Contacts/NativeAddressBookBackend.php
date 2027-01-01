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

        return $this->collect($book->list_records(), $bookId, null, $limit, $offset);
    }

    public function searchContacts(string $query, ?string $bookId, int $limit, int $offset): array
    {
        $books = $bookId === null ? $this->sources() : [['id' => $bookId]];
        $rows = [];
        foreach ($books as $source) {
            $id = (string) $source['id'];
            $rows = array_merge($rows, $this->collect(
                $this->book($id)->search('name', $query),
                $id,
                $query,
                $limit,
                $offset
            ));
        }

        return array_slice($rows, 0, $limit);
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
            // System sources such as collected recipients/senders are excluded
            // to avoid exposing other people's addresses.
            if ($id === '' || str_starts_with($id, '-') || $id === 'sql') {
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
    private function collect(
        \rcube_addressbook_results|\rcube_result_set $result,
        string $bookId,
        ?string $query,
        int $limit,
        int $offset
    ): array {
        $rows = [];
        while (true) {
            $row = $result->next();
            if (!is_array($row)) {
                break;
            }
            $contact = $this->normalize($row, $bookId);
            if ($contact !== null && ($query === null || $this->matches($contact, $query))) {
                $rows[] = $contact;
            }
        }

        return array_slice($rows, $offset, $limit);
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
