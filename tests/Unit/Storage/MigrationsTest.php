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
    public function testEnsureSchemaAndVersion(): void
    {
        \rcube_db::$state = new FakeDbState();
        $migrations = new Migrations(dirname(__DIR__, 3) . '/SQL');
        $migrations->ensureSchema();
        $migrations->ensureSchema();

        self::assertSame(Migrations::SCHEMA_VERSION, $migrations->schemaVersion());
    }

    public function testMissingSqlDirectoryFailsClosed(): void
    {
        \rcube_db::$state = new FakeDbState();
        $migrations = new Migrations(sys_get_temp_dir() . '/does-not-exist-' . bin2hex(random_bytes(4)));

        $this->expectException(MigrationException::class);
        $migrations->ensureSchema();
    }

    public function testRepositoryTableAndDbAccessors(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository();

        self::assertSame('roundcube_mcp_clients', $repo->table('roundcube_mcp_clients'));
        self::assertInstanceOf(\rcube_db::class, $repo->db());
    }
}
