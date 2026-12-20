<?php

/**
 * Minimal scaffold stub for PHPStan only (roadmap R03).
 *
 * Declares the Roundcube database surface used by the plugin. Names mirror
 * the upstream Roundcube API, so Sonar's naming and unused-parameter rules
 * are suppressed here.
 */
class rcube_db // NOSONAR - upstream Roundcube class name
{
    /** @var string */
    public $db_provider; // NOSONAR - upstream property name

    public function db_connect(string $mode = ''): bool // NOSONAR - upstream API
    {
    }

    public function is_connected(): bool // NOSONAR - upstream API
    {
    }

    /**
     * @return list<string>
     */
    public function list_tables(?string $schema = null): array // NOSONAR - upstream API
    {
    }

    public function table_name(string $name, bool $quoted = false): string // NOSONAR - upstream API
    {
    }

    public function exec_script(string $sql): bool // NOSONAR - upstream API
    {
    }

    /**
     * @return mixed
     */
    public function query(mixed ...$args) // NOSONAR - upstream API
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function fetch_assoc(mixed $result): ?array // NOSONAR - upstream API
    {
    }

    /**
     * @return string|false
     */
    public function is_error() // NOSONAR - upstream API
    {
    }
}
