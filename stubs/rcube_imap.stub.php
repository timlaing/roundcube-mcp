<?php

/**
 * Minimal native Roundcube IMAP/storage stub for PHPStan (roadmap R07).
 */
class rcube_imap_generic // NOSONAR - upstream API
{
    public function fetchHeader(string $mailbox, int|string $id, bool $is_uid = false, bool $bodystr = false): mixed // NOSONAR - upstream API
    {
    }
}

class rcube_result_index // NOSONAR - upstream API
{
    /**
     * @return list<string>
     */
    public function get(): array // NOSONAR - upstream API
    {
    }
}

class rcube_imap // NOSONAR - upstream API
{
    public string $folder = 'INBOX';

    public function list_folders(): array // NOSONAR - upstream API
    {
    }

    public function count(string $folder = '', string $mode = 'ALL'): int // NOSONAR - upstream API
    {
    }

    public function search(string $folder = '', string $search = 'ALL', ?string $charset = null): rcube_result_index // NOSONAR - upstream API
    {
    }

    public function get_message_headers(int|string $uid, ?string $folder = null, bool $force = false): mixed // NOSONAR - upstream API
    {
    }

    public function get_message(int|string $uid, ?string $folder = null): mixed // NOSONAR - upstream API
    {
    }

    public function get_message_part(int|string $uid, int|string $part = 1, mixed $o_part = null, mixed $print = null, mixed $fp = null, bool $skip_charset_conv = false, int $max_bytes = 0, bool $formatted = true): mixed // NOSONAR - upstream API
    {
    }

    public function move_message(array|string $uids, string $folder, ?string $from = null): bool // NOSONAR - upstream API
    {
    }

    public function set_flags(array|string $uids, string $flags, ?string $folder = null): bool // NOSONAR - upstream API
    {
    }

    public function set_flag(array|string $uids, string $flag, ?string $folder = null, bool $skip_cache = false): bool // NOSONAR - upstream API
    {
    }

    public function create_folder(string $folder, bool $subscribe = true): bool // NOSONAR - upstream API
    {
    }

    public function rename_folder(string $old, string $new): bool // NOSONAR - upstream API
    {
    }

    public function save_message(string $folder, mixed &$message, string $headers = '', bool $is_file = false, array $flags = [], mixed $date = null, bool $binary = false): int|false // NOSONAR - upstream API
    {
    }

    public function get_raw_body(int|string $uid): string|false // NOSONAR - upstream API
    {
    }
}
