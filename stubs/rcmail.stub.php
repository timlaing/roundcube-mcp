<?php

/**
 * Minimal Roundcube rcmail stub for PHPStan (roadmap R06/R09).
 */
class rcube_user_stub // NOSONAR - upstream API
{
    public mixed $ID = null;
    public mixed $identities = [];

    public function get_identity(): mixed // NOSONAR - upstream API
    {
    }
}

class rcmail // NOSONAR - upstream Roundcube class name
{
    public string $task = '';
    public rcube_user_stub $user;
    public mixed $config = null;
    public mixed $output = null;
    public mixed $plugins = null;
    public rcube_smtp $smtp;

    public static function get_instance(string $action = '', ?array $args = null): self // NOSONAR - upstream API
    {
    }

    public function get_request_token(): string // NOSONAR - upstream API
    {
    }

    public function get_storage(): rcube_imap // NOSONAR - upstream API
    {
    }

    public function get_address_book(int|string $id, bool $writable = false, bool $fallback = true): ?rcube_addressbook // NOSONAR - upstream API
    {
    }

    /** @return mixed */
    public function get_address_sources(bool $writeable = false, bool $skip_hidden = false): mixed // NOSONAR - upstream API
    {
    }

    public function smtp_init(bool $use_submit_conn = false): void // NOSONAR - upstream API
    {
    }

    public function login(string $user, string $password, string $host = ''): bool // NOSONAR - upstream API
    {
    }

    public function decrypt(string $data): string|false // NOSONAR - upstream API
    {
    }
}
