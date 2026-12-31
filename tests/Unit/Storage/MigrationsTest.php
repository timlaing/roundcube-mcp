<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Storage;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Storage\MigrationException;
use RoundcubeMcp\Storage\Migrations;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class MigrationsTest extends TestCase
{
    protected function setUp(): void
    {
        \rcube_db::$state = new FakeDbState();
        \rcmail_utils::$db = null;
    }

    public function testEnsureSchemaAndVersion(): void
    {
        $migrations = new Migrations(dirname(__DIR__, 3) . '/SQL');
        $migrations->ensureSchema();
        $migrations->ensureSchema();

        self::assertSame(Migrations::SCHEMA_VERSION, $migrations->schemaVersion());
    }

    public function testOrderedUpdatesWidenClientIdForEveryProvider(): void
    {
        $sqlDir = dirname(__DIR__, 3) . '/SQL';
        foreach (['mysql', 'pgsql', 'sqlite'] as $provider) {
            \rcube_db::$state = new FakeDbState();
            $db = new \rcube_db();
            $db->db_provider = $provider;
            \rcmail_utils::$db = $db;
            \rcube_db::$state->rows['roundcube_mcp_schema'] = [['version' => '3']];

            $migrations = new Migrations($sqlDir);
            self::assertSame(3, $migrations->schemaVersion());
            $migrations->ensureSchema();

            self::assertSame(Migrations::SCHEMA_VERSION, $migrations->schemaVersion());
            $updates = \rcube_db::$state->scripts;
            self::assertCount(3, $updates, $provider);
            self::assertStringContainsString('roundcube_mcp_client_backends', $updates[2], $provider);
            $update = $updates[1];
            $expectedTables = $provider === 'sqlite'
                ? ['roundcube_mcp_grants', 'roundcube_mcp_activity']
                : [
                    'roundcube_mcp_grants',
                    'roundcube_mcp_auth_codes',
                    'roundcube_mcp_access_tokens',
                    'roundcube_mcp_refresh_tokens',
                    'roundcube_mcp_activity',
                ];
            foreach ($expectedTables as $table) {
                self::assertStringContainsString($table, $update, $provider . ': ' . $table);
            }
            if ($provider !== 'sqlite') {
                self::assertStringContainsString('512', $update, $provider);
            }
        }
    }

    public static function historicalVersions(): array
    {
        return [[0], [1], [2], [3]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('historicalVersions')]
    public function testHistoricalVersionsApplyV4Update(int $version): void
    {
        \rcube_db::$state = new FakeDbState();
        if ($version > 0) {
            \rcube_db::$state->rows['roundcube_mcp_schema'] = [['version' => (string) $version]];
        }

        $migrations = new Migrations(dirname(__DIR__, 3) . '/SQL');
        $migrations->ensureSchema();

        self::assertSame(Migrations::SCHEMA_VERSION, $migrations->schemaVersion());
        self::assertCount(3, \rcube_db::$state->scripts);
        self::assertStringContainsString('roundcube_mcp_grants', \rcube_db::$state->scripts[1]);
    }

    public function testFailedVersionInsertFailsClosed(): void
    {
        \rcube_db::$state = new FakeDbState();
        $db = new \rcube_db();
        $db->db_provider = 'sqlite';
        $db->failOnVersionInsert = true;
        \rcmail_utils::$db = $db;
        \rcube_db::$state->rows['roundcube_mcp_schema'] = [['version' => '3']];

        $this->expectException(MigrationException::class);
        try {
            (new Migrations(dirname(__DIR__, 3) . '/SQL'))->ensureSchema();
        } finally {
            self::assertSame(3, (new Migrations(dirname(__DIR__, 3) . '/SQL'))->schemaVersion());
        }
    }

    public function testUnreadableSqlFileFailsWithoutRecordingVersion(): void
    {
        $dir = sys_get_temp_dir() . '/rcmcp-migrations-' . bin2hex(random_bytes(6));
        mkdir($dir . '/updates/sqlite', 0700, true);
        copy(dirname(__DIR__, 3) . '/SQL/sqlite.initial.sql', $dir . '/sqlite.initial.sql');
        $update = $dir . '/updates/sqlite/0004-cimd-client-id.sql';
        $later = $dir . '/updates/sqlite/0005-client-session-backends.sql';
        copy(dirname(__DIR__, 3) . '/SQL/updates/sqlite/0004-cimd-client-id.sql', $update);
        copy(dirname(__DIR__, 3) . '/SQL/updates/sqlite/0005-client-session-backends.sql', $later);
        chmod($update, 0000);
        \rcube_db::$state->rows['roundcube_mcp_schema'] = [['version' => '3']];

        try {
            $this->expectException(MigrationException::class);
            (new Migrations($dir))->ensureSchema();
        } finally {
            chmod($update, 0600);
            @unlink($update);
            @unlink($later);
            @unlink($dir . '/sqlite.initial.sql');
            @rmdir($dir . '/updates/sqlite');
            @rmdir($dir . '/updates');
            @rmdir($dir);
        }
    }

    public function testMissingUpdateFileFailsClosed(): void
    {
        $dir = sys_get_temp_dir() . '/rcmcp-migrations-' . bin2hex(random_bytes(6));
        mkdir($dir . '/updates/sqlite', 0700, true);
        copy(dirname(__DIR__, 3) . '/SQL/sqlite.initial.sql', $dir . '/sqlite.initial.sql');
        \rcube_db::$state->rows['roundcube_mcp_schema'] = [['version' => '3']];

        try {
            $this->expectException(MigrationException::class);
            (new Migrations($dir))->ensureSchema();
        } finally {
            @unlink($dir . '/sqlite.initial.sql');
            @rmdir($dir . '/updates/sqlite');
            @rmdir($dir . '/updates');
            @rmdir($dir);
        }
    }

    public function testMissingSqlDirectoryFailsClosed(): void
    {
        $migrations = new Migrations(sys_get_temp_dir() . '/does-not-exist-' . bin2hex(random_bytes(4)));

        $this->expectException(MigrationException::class);
        $migrations->ensureSchema();
    }

    public function testRepositoryTableAndDbAccessors(): void
    {
        $repo = new Repository();

        self::assertSame('roundcube_mcp_clients', $repo->table('roundcube_mcp_clients'));
        self::assertInstanceOf(\rcube_db::class, $repo->db());
    }
}
