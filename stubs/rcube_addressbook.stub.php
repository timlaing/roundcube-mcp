<?php

/**
 * Minimal native Roundcube address book stub for PHPStan (roadmap R11).
 */
class rcube_addressbook_results // NOSONAR - upstream API
{
    public int $count = 0;

    public function next(): array|false // NOSONAR - upstream API
    {
    }
}

class rcube_addressbook // NOSONAR - upstream API
{
    public function list_records(?string $search = null, ?string $field = null): rcube_addressbook_results // NOSONAR - upstream API
    {
    }

    public function search(string $field, string $value, int $mode = 1): rcube_addressbook_results // NOSONAR - upstream API
    {
    }

    public function get_record(string $id, bool $assoc = false): ?array // NOSONAR - upstream API
    {
    }

    public function insert(array $record): string|false // NOSONAR - upstream API
    {
    }

    public function update(array $record, string $id): bool // NOSONAR - upstream API
    {
    }

    public function delete(string|array $ids): bool // NOSONAR - upstream API
    {
    }
}
