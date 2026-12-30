<?php

declare(strict_types=1);

namespace RoundcubeMcp\Contacts;

use RoundcubeMcp\Exception\PluginException;

/**
 * Native Roundcube personal address book adapter (roadmap R11).
 *
 * Opens only the user's writable personal address book (id 0). Global, shared
 * and LDAP directory stores are never queried.
 */
final class NativeContactBackend implements ContactBackend
{
    public function listContacts(int $limit, int $offset): array
    {
        $book = $this->book();
        $result = $book->list_records();
        return $this->collect($result, $limit, $offset);
    }

    public function searchContacts(string $query, int $limit, int $offset): array
    {
        $book = $this->book();
        $result = $book->search('name', $query);
        return $this->collect($result, $limit, $offset);
    }

    public function getContact(string $contactId): ?array
    {
        if ($contactId === '') {
            return null;
        }

        return $this->normalize($this->book()->get_record($contactId, true));
    }

    public function saveContact(?string $contactId, array $data): ?array
    {
        $book = $this->book();
        $record = ['name' => $data['name'] ?? ''];
        if (isset($data['email']) && is_string($data['email']) && $data['email'] !== '') {
            $record['email:home'] = $data['email'];
        }
        if (isset($data['phone']) && is_string($data['phone']) && $data['phone'] !== '') {
            $record['phone:home'] = $data['phone'];
        }

        if ($contactId === null) {
            $id = $book->insert($record);
            if ($id === false) {
                return null;
            }
        } else {
            if ($book->update($record, $contactId) === false) {
                return null;
            }
            $id = $contactId;
        }

        return $this->normalize(['ID' => (string) $id] + $record);
    }

    public function deleteContact(string $contactId): bool
    {
        if ($contactId === '') {
            return false;
        }

        return (bool) $this->book()->delete($contactId);
    }

    private function book(): \rcube_addressbook
    {
        $book = \rcmail::get_instance()->get_address_book(0, true);
        if ($book === null) {
            throw new PluginException('Personal address book is unavailable (roadmap R11).');
        }

        return $book;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collect(\rcube_addressbook_results|\rcube_result_set $result, int $limit, int $offset): array
    {
        if (isset($result->records) && is_array($result->records)) {
            return $this->collectRows($result->records, $limit, $offset);
        }

        $rows = [];
        while (true) {
            $row = $result->next();
            if (!is_array($row)) {
                break;
            }
            $rows[] = $row;
        }

        return $this->collectRows($rows, $limit, $offset);
    }

    /**
     * @param array<int, mixed> $rows
     * @return list<array<string, mixed>>
     */
    private function collectRows(array $rows, int $limit, int $offset): array
    {
        $selected = array_slice($rows, $offset, $limit);
        $out = [];
        foreach ($selected as $row) {
            if (!is_array($row)) {
                continue;
            }
            $normalized = $this->normalize($row);
            if ($normalized !== null) {
                $out[] = $normalized;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed>|null $row
     * @return array<string, mixed>|null
     */
    private function normalize(?array $row): ?array
    {
        if (!is_array($row)) {
            return null;
        }

        $id = (string) ($row['ID'] ?? '');
        if ($id === '') {
            return null;
        }

        $name = $row['name'] ?? '';
        $email = $row['email:home'] ?? $row['email'] ?? '';
        if (is_array($email)) {
            $email = $email[0] ?? '';
        }

        return [
            'id' => $id,
            'name' => is_string($name) ? $name : '',
            'email' => is_string($email) ? $email : '',
        ];
    }
}
