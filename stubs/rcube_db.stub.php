<?php

/**
 * Minimal scaffold stub for PHPStan only (roadmap R03).
 *
 * Declares the Roundcube database surface used by the plugin until
 * version-compatible stubs are expanded for 1.6/1.7.
 */
class rcube_db
{
    /** @var string */
    public $db_provider;

    public function db_connect(string $mode = ''): bool
    {
    }

    public function is_connected(): bool
    {
    }

    /**
     * @return list<string>
     */
    public function list_tables(?string $schema = null): array
    {
    }

    public function table_name(string $name, bool $quoted = false): string
    {
    }

    public function exec_script(string $sql): bool
    {
    }

    /**
     * @return mixed
     */
    public function query(mixed ...$args)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetch_assoc(mixed $result): ?array
    {
    }

    /**
     * @return string|false
     */
    public function is_error()
    {
    }
}
