<?php

declare(strict_types=1);

namespace RoundcubeMcp\Storage;

/**
 * Runs the plugin's SQL schema through Roundcube's existing database handle
 * (roadmap R03).
 *
 * The initial schema comes from SQL/<db_provider>.initial.sql and is executed
 * with rcube_db::exec_script(), which is table-prefix aware. Statements are
 * idempotent, so this is safe on every request. Ordered updates live in
 * SQL/updates/<db_provider>/NNNN-*.sql, where NNNN is the resulting schema
 * version, and are applied one version at a time with a version row inserted
 * after each successful script.
 *
 * Deliberately avoids list_tables() (cached per connection) and any query
 * expected to fail (it poisons rcube_db's error state).
 */
final class Migrations
{
    public const SCHEMA_VERSION = 4;

    public function __construct(private readonly string $sqlDir)
    {
    }

    /**
     * Create the plugin schema and version row when absent, then apply ordered
     * updates up to SCHEMA_VERSION.
     */
    public function ensureSchema(): void
    {
        $db = \rcmail_utils::db();
        $file = $this->sqlDir . '/' . $db->db_provider . '.initial.sql';

        if (!is_file($file)) {
            throw new MigrationException("Migration file not found: {$file}");
        }

        if (!$db->exec_script((string) file_get_contents($file))) {
            throw new MigrationException('Initial schema migration failed: ' . (string) $db->is_error());
        }

        $version = $this->schemaVersion();
        if ($version === 0) {
            $db->query(
                'INSERT INTO ' . $db->table_name('roundcube_mcp_schema') . ' (version) VALUES (?)',
                self::SCHEMA_VERSION
            );

            return;
        }

        if ($version >= self::SCHEMA_VERSION) {
            return;
        }

        foreach ($this->pendingUpdates($db->db_provider, $version) as $targetVersion => $updateFile) {
            if (!$db->exec_script((string) file_get_contents($updateFile))) {
                throw new MigrationException(
                    "Schema update {$targetVersion} failed: " . (string) $db->is_error()
                );
            }

            $db->query(
                'INSERT INTO ' . $db->table_name('roundcube_mcp_schema') . ' (version) VALUES (?)',
                $targetVersion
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

    /**
     * Ordered update scripts for every version after $current up to SCHEMA_VERSION.
     *
     * @return array<int, string> Keyed by target schema version.
     */
    private function pendingUpdates(string $provider, int $current): array
    {
        $dir = $this->sqlDir . '/updates/' . $provider;
        if (!is_dir($dir)) {
            throw new MigrationException("Migration update directory not found: {$dir}");
        }

        $files = [];
        foreach (glob($dir . '/*.sql') ?: [] as $path) {
            $name = basename($path);
            if (preg_match('/^(\d{4})-[a-z0-9-]+\.sql$/', $name, $matches) === 1) {
                $files[(int) $matches[1]] = $path;
            }
        }

        $pending = [];
        for ($version = $current + 1; $version <= self::SCHEMA_VERSION; $version++) {
            if (!isset($files[$version])) {
                throw new MigrationException("Missing schema update file for version {$version} in {$dir}");
            }
            $pending[$version] = $files[$version];
        }

        ksort($pending);

        return $pending;
    }
}
