<?php

declare(strict_types=1);

/**
 * In-memory test doubles for native Roundcube classes.
 *
 * Loaded only in PHPUnit bootstrap. No real Roundcube installation, mailbox,
 * credentials or network is involved.
 */

namespace RoundcubeMcp\Tests\Support {
    final class FakeDbState
    {
        /** @var array<string, list<array<string, mixed>>> */
        public array $rows = [];

        /** @var list<string> */
        public array $scripts = [];

        public function reset(): void
        {
            $this->rows = [];
            $this->scripts = [];
        }

        /**
         * @return list<array<string, mixed>>
         */
        public function &table(string $name): array
        {
            return $this->rows[$name];
        }
    }
}

namespace {
    use RoundcubeMcp\Tests\Support\FakeDbState;

    class rcube_db // NOSONAR - test double for native API
    {
        public string $db_provider = 'sqlite';
        public static ?FakeDbState $state = null;
        public bool $fail = false;
        public bool $failOnVersionInsert = false;

        public function table_name(string $name, bool $quoted = false): string
        {
            return str_replace('`', '', $name);
        }

        public function exec_script(string $sql): bool
        {
            self::$state ??= new FakeDbState();
            self::$state->scripts[] = $sql;

            return !$this->fail;
        }

        public function is_error(): string
        {
            return 'fake db error';
        }

        public function fetch_assoc(mixed $result): ?array
        {
            return $result instanceof FakeResult ? $result->fetch_assoc() : null;
        }

        public function query(mixed ...$args): mixed
        {
            if ($this->fail) {
                return false;
            }
            self::$state ??= new FakeDbState();
            $sql = (string) array_shift($args);
            if ($this->failOnVersionInsert && str_starts_with($sql, 'INSERT INTO roundcube_mcp_schema')) {
                return false;
            }
            $table = $this->extractTable($sql);

            if ($table === '') {
                return false;
            }
            self::$state->rows[$table] ??= [];

            if (str_starts_with($sql, 'INSERT INTO ')) {
                $cols = $this->extractColumns($sql);
                $literals = $this->extractLiterals($sql);
                $row = [];
                $argIndex = 0;
                foreach ($cols as $i => $col) {
                    $row[$col] = $literals[$i] ?? ($args[$argIndex++] ?? null);
                }
                if (array_key_exists('id', $row) && $row['id'] === null) {
                    $row['id'] = count(self::$state->rows[$table]) + 1;
                }
                if ($this->primaryKey($table, $row) !== '') {
                    $key = $this->primaryKey($table, $row);
                    foreach (self::$state->rows[$table] as $idx => $existing) {
                        if ($this->primaryKey($table, $existing) === $key) {
                            self::$state->rows[$table][$idx] = $row;

                            return true;
                        }
                    }
                }
                self::$state->rows[$table][] = $row;

                return true;
            }

            if (str_starts_with($sql, 'UPDATE ')) {
                foreach (self::$state->rows[$table] as &$row) {
                    if ($this->matchesWhere($sql, $args, $row)) {
                        foreach ($this->extractAssignments($sql) as $assignment) {
                            $row[$assignment['col']] = $assignment['placeholder']
                                ? ($args[$assignment['index']] ?? null)
                                : $assignment['value'];
                        }
                    }
                }
                unset($row);

                return true;
            }

            if (str_starts_with($sql, 'DELETE FROM ')) {
                $kept = [];
                foreach (self::$state->rows[$table] as $row) {
                    if (!$this->matchesWhere($sql, $args, $row)) {
                        $kept[] = $row;
                    }
                }
                self::$state->rows[$table] = $kept;

                return true;
            }

            if (str_starts_with($sql, 'SELECT COUNT(*)')) {
                $count = 0;
                foreach (self::$state->rows[$table] as $row) {
                    $count += $this->matchesWhere($sql, $args, $row) ? 1 : 0;
                }

                return new FakeResult([['c' => (string) $count]]);
            }

            $rows = [];
            foreach (self::$state->rows[$table] as $row) {
                if ($this->matchesWhere($sql, $args, $row)) {
                    $rows[] = $row;
                }
            }
            if (str_contains($sql, 'ORDER BY id DESC LIMIT')) {
                $rows = array_reverse($rows);
            }
            if (str_contains($sql, 'ORDER BY version DESC')) {
                usort($rows, static fn (array $a, array $b): int => (int) $b['version'] <=> (int) $a['version']);
            }
            if (preg_match('/LIMIT (\d+)/', $sql, $m) === 1) {
                $rows = array_slice($rows, 0, (int) $m[1]);
            }

            return new FakeResult($rows);
        }

        private function extractTable(string $sql): string
        {
            if (preg_match('/(?:FROM|INTO|UPDATE)\s+`?([a-z0-9_]+)`?/i', $sql, $m) === 1) {
                return $m[1];
            }

            return '';
        }

        /**
         * @return list<string>
         */
        private function extractColumns(string $sql): array
        {
            if (preg_match('/\(([^)]+)\)\s*VALUES/i', $sql, $m) !== 1) {
                return [];
            }

            return array_map(static fn (string $c): string => trim($c, " `\t"), explode(',', $m[1]));
        }

        /**
         * @return array<int, string|null>
         */
        private function extractLiterals(string $sql): array
        {
            if (preg_match('/\(([^)]+)\)\s*VALUES\s*\(([^)]+)\)/i', $sql, $m) !== 1) {
                return [];
            }
            $values = array_map(static fn (string $v): string => trim($v), explode(',', $m[2]));

            return array_map(
                static fn (string $v): ?string => $v === '?' ? null : trim($v, "'"),
                $values
            );
        }

        /**
         * @return list<array{col: string, placeholder: bool, index: int, value: string}>
         */
        private function extractAssignments(string $sql): array
        {
            if (preg_match('/SET\s+(.+?)(?:\s+WHERE|$)/is', $sql, $m) !== 1) {
                return [];
            }
            $parts = explode(',', $m[1]);
            $out = [];
            $index = 0;
            foreach ($parts as $part) {
                if (preg_match('/`?([a-z0-9_]+)`?\s*=\s*(\?|\S+)/i', $part, $mm) === 1) {
                    $placeholder = $mm[2] === '?';
                    $out[] = [
                        'col' => $mm[1],
                        'placeholder' => $placeholder,
                        'index' => $placeholder ? $index++ : -1,
                        'value' => $placeholder ? '' : trim($mm[2], "'"),
                    ];
                }
            }

            return $out;
        }

        /**
         * @param list<mixed>       $args
         * @param array<string, mixed> $row
         */
        private function matchesWhere(string $sql, array $args, array $row): bool
        {
            if (preg_match('/WHERE\s+(.+)$/is', $sql, $m) !== 1) {
                return true;
            }
            $where = $m[1];
            // Strip clauses after the conditions.
            $where = preg_replace('/\s+(?:ORDER BY|LIMIT)\b.*$/is', '', $where) ?? $where;
            preg_match_all('/`?([a-z0-9_]+)`?\s*(=|>=|<)\s*\?/i', $where, $matches, PREG_SET_ORDER);
            $argIndex = $this->assignmentCount($sql);
            foreach ($matches as $match) {
                $col = $match[1];
                $value = (string) ($args[$argIndex++] ?? '');
                $actual = (string) ($row[$col] ?? '');
                $ok = match ($match[2]) {
                    '=' => $actual === $value,
                    '>=' => strcmp($actual, $value) >= 0,
                    '<' => strcmp($actual, $value) < 0,
                    default => false,
                };
                if (!$ok) {
                    return false;
                }
            }

            return true;
        }

        private function assignmentCount(string $sql): int
        {
            if (str_starts_with($sql, 'UPDATE ') && preg_match('/SET\s+(.+?)\s+WHERE/is', $sql, $m) === 1) {
                return substr_count($m[1], '?');
            }

            return 0;
        }

        /**
         * @param array<string, mixed> $row
         */
        private function primaryKey(string $table, array $row): string
        {
            $keys = [
                'roundcube_mcp_clients' => ['client_id'],
                'roundcube_mcp_grants' => ['id', 'user_id', 'client_id'],
                'roundcube_mcp_auth_codes' => ['code_id'],
                'roundcube_mcp_access_tokens' => ['token_id'],
                'roundcube_mcp_refresh_tokens' => ['token_id'],
                'roundcube_mcp_credentials' => ['user_id'],
                'roundcube_mcp_activity' => ['id'],
            ][$table] ?? ['id'];

            foreach ($keys as $key) {
                if (isset($row[$key])) {
                    return $table . ':' . (string) $row[$key];
                }
            }

            return '';
        }
    }

    final class FakeResult
    {
        /** @var list<array<string, mixed>> */
        private array $rows;
        private int $index = 0;

        /**
         * @param list<array<string, mixed>> $rows
         */
        public function __construct(array $rows)
        {
            $this->rows = $rows;
        }

        /**
         * @return array<string, mixed>|null
         */
        public function fetch_assoc(): ?array
        {
            return $this->rows[$this->index++] ?? null;
        }
    }

    class rcube_smtp // NOSONAR - test double
    {
        public static bool $sent = false;

        public function send_mail(string $from, array $to, array $headers = [], string $body = ''): bool
        {
            self::$sent = true;

            return true;
        }

        public function disconnect(): void
        {
        }
    }

    class rcube_user_stub // NOSONAR - test double
    {
        public mixed $ID = 1;
        public array $identities = [];
        public mixed $identity = null;

        public function get_identity(): mixed
        {
            return $this->identity;
        }
    }

    class rcube_result_index // NOSONAR - test double
    {
        /** @param list<string> $uids */
        public function __construct(private array $uids = [])
        {
        }

        /** @return list<string> */
        public function get(): array
        {
            return $this->uids;
        }
    }

    class rcube_imap // NOSONAR - test double
    {
        /** @var list<string> */
        public array $folders = ['INBOX', 'Private'];
        /** @var array<string, int> */
        public array $counts = ['ALL' => 2, 'UNSEEN' => 1];
        /** @var list<object> */
        public array $headers = [];
        /** @var mixed */
        public mixed $message = null;
        /** @var mixed */
        public mixed $part = 'synthetic part body';
        public bool $ok = true;

        public function list_folders(): array
        {
            return $this->folders;
        }

        public function count(string $folder = '', string $mode = 'ALL'): int
        {
            return $this->counts[$mode] ?? 0;
        }

        public function search(string $folder = '', string $search = 'ALL', ?string $charset = null): rcube_result_index
        {
            return new rcube_result_index(['1', '2']);
        }

        public function get_message_headers(int|string $uid, ?string $folder = null, bool $force = false): mixed
        {
            return $this->headers[0] ?? null;
        }

        public function get_message(int|string $uid, ?string $folder = null): mixed
        {
            return $this->message;
        }

        public function get_message_part(int|string $uid, int|string $part = 1, mixed $o_part = null, mixed $print = null, mixed $fp = null, bool $skip_charset_conv = false, int $max_bytes = 0, bool $formatted = true): mixed
        {
            return $this->part;
        }

        public function move_message(array|string $uids, string $folder, ?string $from = null): bool
        {
            return $this->ok;
        }

        public function set_folder(string $folder): void
        {
        }

        public function set_flags(array|string $uids, string $flags, ?string $folder = null): bool
        {
            return $this->ok;
        }

        public function set_flag(array|string $uids, string $flag, ?string $folder = null, bool $skip_cache = false): bool
        {
            return $this->ok;
        }

        public function create_folder(string $folder, bool $subscribe = true): bool
        {
            return $this->ok;
        }

        public function rename_folder(string $old, string $new): bool
        {
            return $this->ok;
        }

        public function save_message(string $folder, mixed &$message, string $headers = '', bool $is_file = false, array $flags = [], mixed $date = null, bool $binary = false): int|false
        {
            return $this->ok ? 42 : false;
        }

        public function get_raw_body(int|string $uid): string|false
        {
            return "To: bob@example.test\r\nSubject: Synthetic\r\n\r\nSynthetic body";
        }

        public function get_raw_headers(int|string $uid): string|false
        {
            return "To: bob@example.test\r\nSubject: Synthetic";
        }
    }

    class rcube_addressbook_results // NOSONAR - test double
    {
        /** @param list<array<string, mixed>> $rows */
        public function __construct(private array $rows = [])
        {
        }

        public int $count = 1;

        /** @return array<string, mixed>|false */
        public function next(): array|false
        {
            return array_shift($this->rows) ?: false;
        }
    }

    class rcube_addressbook // NOSONAR - test double
    {
        /** @var list<array<string, mixed>> */
        public array $records = [];

        public function list_records(?string $search = null, ?string $field = null): rcube_addressbook_results
        {
            return new rcube_addressbook_results($this->records);
        }

        public function search(mixed $field, string $value, int $mode = 1): rcube_addressbook_results
        {
            return new rcube_addressbook_results($this->records);
        }

        public function get_record(string $id): ?array
        {
            foreach ($this->records as $record) {
                if ((string) ($record['ID'] ?? '') === $id) {
                    return $record;
                }
            }

            return null;
        }

        public function insert(array $record): string|false
        {
            $record['ID'] = '9';
            $this->records[] = $record;

            return '9';
        }

        public function update(array $record, string $id): bool
        {
            return true;
        }

        public function delete(string|array $ids): bool
        {
            return true;
        }
    }

    class rcmail_utils // NOSONAR - test double
    {
        public static ?rcube_db $db = null;

        public static function db(): rcube_db
        {
            return self::$db ?? new rcube_db();
        }
    }

    class rcmail // NOSONAR - test double
    {
        public static ?self $instance = null;
        public string $task = '';
        public rcube_user_stub $user;
        public mixed $config = null;
        public mixed $plugins = null;
        public mixed $output = null;
        public rcube_smtp $smtp;
        public rcube_imap $storage;
        public ?rcube_addressbook $book = null;
        /** @var array<string, array<string, mixed>> */
        public array $sources = [];
        public bool $loginOk = true;
        /** @var array{user: string, password: string, host: string}|null */
        public ?array $lastLogin = null;

        public function __construct()
        {
            $this->user = new rcube_user_stub();
            $this->smtp = new rcube_smtp();
            $this->storage = new rcube_imap();
        }

        public static function get_instance(string $action = '', ?array $args = null): self
        {
            self::$instance ??= new self();

            return self::$instance;
        }

        public function get_request_token(): string
        {
            return 'synthetic-csrf';
        }

        public function get_storage(): rcube_imap
        {
            return $this->storage;
        }

        public function get_address_book(int|string $id, bool $writable = false, bool $fallback = true): ?rcube_addressbook
        {
            return $this->book ??= new rcube_addressbook();
        }

        /** @return array<string, array<string, mixed>> */
        public function get_address_sources(bool $writeable = false, bool $skip_hidden = false): array
        {
            return $this->sources;
        }

        public function smtp_init(bool $use_submit_conn = false): void
        {
        }

        public function login(string $user, string $password, string $host = ''): bool
        {
            $this->lastLogin = ['user' => $user, 'password' => $password, 'host' => $host];

            return $this->loginOk;
        }

        public function decrypt(string $data): string|false
        {
            $plain = base64_decode($data, true);

            return $plain === false ? false : $plain;
        }
    }
}
