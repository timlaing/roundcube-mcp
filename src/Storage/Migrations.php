<?php

declare(strict_types=1);

namespace RoundcubeMcp\Storage;

use RuntimeException;

/**
 * Runs the plugin's SQL schema through Roundcube's existing database handle
 * (roadmap R03).
 *
 * The initial schema comes from SQL/<db_provider>.initial.sql and is executed
 * with rcube_db::exec_script(), which is table-prefix aware. Statements are
 * idempotent, so this is safe on every request. Future updates are numbered
 * files under SQL/updates/<db_provider>/ applied in order.
 *
 * Deliberately avoids list_tables() (cached per connection) and any query
 * expected to fail (it poisons rcube_db's error state).
 */
final class Migrations
{
    public const SCHEMA_VERSION = 1;

    public function __construct(private readonly string $sqlDir)
    {
    }

    /**
     * Create the plugin schema and version row when absent.
     */
    public function ensureSchema(): void
    {
        $db = \rcmail_utils::db();
        $file = $this->sqlDir . '/' . $db->db_provider . '.initial.sql';

        if (!is_file($file)) {
            throw new RuntimeException("Migration file not found: {$file}");
        }

        if (!$db->exec_script((string) file_get_contents($file))) {
            throw new RuntimeException('Initial schema migration failed: ' . (string) $db->is_error());
        }

        if ($this->schemaVersion() === 0) {
            $db->query(
                'INSERT INTO ' . $db->table_name('roundcube_mcp_schema') . ' (version) VALUES (?)',
                self::SCHEMA_VERSION
            );
        }
    }

    /**
     * Current schema version, or 0 when no version row exists yet.
     */
    public function schemaVersion(): int
    {
        $db = \rcmail_utils::db();
        $result = $db->query(
            'SELECT version FROM ' . $db->table_name('roundcube_mcp_schema') . ' ORDER BY version DESC LIMIT 1'
        );

        if (!$result) {
            return 0;
        }

        $row = $db->fetch_assoc($result);

        return is_array($row) ? (int) $row['version'] : 0;
    }
}
