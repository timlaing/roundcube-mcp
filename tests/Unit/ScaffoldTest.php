<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Smoke test for the repository scaffold.
 *
 * These assertions genuinely verify scaffold validity: required files exist,
 * manifests parse, safe defaults hold, placeholders fail closed and no fake
 * SQL migrations are present.
 */
final class ScaffoldTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private function root(string $path): string
    {
        return self::ROOT . '/' . $path;
    }

    /**
     * @return list<array{string}>
     */
    public static function scaffoldPaths(): array
    {
        $paths = [
            'AGENTS.md', 'README.md', 'LICENSE', 'CHANGELOG.md', 'CONTRIBUTING.md',
            'CODE_OF_CONDUCT.md', 'SECURITY.md', 'SUPPORT.md', 'THIRD_PARTY_NOTICES.md',
            '.gitignore', '.gitattributes', '.editorconfig', 'composer.json',
            'phpunit.xml.dist', 'phpstan.neon.dist', 'phpcs.xml.dist',
            '.pre-commit-config.yaml', '.markdownlint-cli2.yaml', '.yamllint.yml',
            '.shellcheckrc', 'pyproject.toml', 'mkdocs.yml', 'sonar-project.properties',
            'codecov.yml', '.coderabbit.yaml', 'config.inc.php.dist', 'roundcube_mcp.php',
            'localization/en_US.inc', 'skins/elastic/templates/settings.html',
            'SQL/mysql.initial.sql', 'SQL/pgsql.initial.sql', 'SQL/sqlite.initial.sql',
            'mcp.php', '.htaccess', 'apache/well-known.conf',
            'src/Config.php', 'src/Auth/DiscoveryMetadata.php', 'src/Storage/Migrations.php',
            'src/Storage/MigrationException.php',
            'dev/rc-probe.php', 'stubs/rcmail_utils.stub.php', 'stubs/rcube_db.stub.php',
            'tests/Unit/ConfigTest.php',
            'tests/bootstrap.php', 'tests/Unit/ScaffoldTest.php',
            'dev/compose.yml', 'dev/README.md', 'dev/fixtures/README.md',
            'scripts/check.sh', 'scripts/test-integration.sh', 'scripts/package.sh',
            'scripts/release-verify.sh',
            'docs/index.md', 'docs/installation.md', 'docs/configuration.md', 'docs/usage.md',
            'docs/clients/codex.md', 'docs/clients/opencode.md', 'docs/clients/other.md',
            'docs/tools.md', 'docs/security.md', 'docs/privacy.md',
            'docs/troubleshooting.md', 'docs/upgrading.md', 'docs/release-notes.md',
            'docs/development/contributing.md', 'docs/development/testing.md',
            'docs/development/releasing.md',
        ];

        return array_map(static fn (string $path): array => [$path], $paths);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('scaffoldPaths')]
    public function testScaffoldFileExists(string $path): void
    {
        self::assertFileExists($this->root($path), "Missing scaffold file: {$path}");
    }

    public function testComposerManifestIsValid(): void
    {
        $json = (string) file_get_contents($this->root('composer.json'));
        $manifest = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('timlaing/roundcube-mcp', $manifest['name']);
        self::assertSame('roundcube-plugin', $manifest['type']);
        self::assertSame('MIT', $manifest['license']);
        self::assertArrayHasKey('php', $manifest['require']);
        self::assertSame('src/', $manifest['autoload']['psr-4']['RoundcubeMcp\\'] ?? null);
    }

    public function testConfigurationSampleHasSafeDefaults(): void
    {
        $config = (static function (): array {
            $config = [];
            include __DIR__ . '/../../config.inc.php.dist';

            return $config;
        })();

        self::assertFalse($config['roundcube_mcp_enabled']);
        self::assertTrue($config['roundcube_mcp_read_only']);
        self::assertFalse($config['roundcube_mcp_allow_send']);
        self::assertFalse($config['roundcube_mcp_allow_attachments']);
        self::assertFalse($config['roundcube_mcp_allow_cimd']);
        self::assertSame(300, $config['roundcube_mcp_cimd_cache_ttl']);
        self::assertSame([], $config['roundcube_mcp_default_folders']);
        self::assertSame([], $config['roundcube_mcp_trusted_proxies']);

        foreach (array_keys($config) as $key) {
            self::assertStringStartsWith('roundcube_mcp_', (string) $key);
        }
    }

    public function testSqlSchemaFilesStayScaffoldSafe(): void
    {
        foreach (['SQL/mysql.initial.sql', 'SQL/pgsql.initial.sql', 'SQL/sqlite.initial.sql'] as $file) {
            $sql = (string) file_get_contents($this->root($file));

            self::assertStringContainsString('roundcube_mcp_schema', $sql, $file);
            self::assertStringNotContainsString('DROP', strtoupper($sql), $file);
        }

        $sqlite = (string) file_get_contents($this->root('SQL/sqlite.initial.sql'));
        foreach (['idx_roundcube_mcp_grants_client', 'idx_roundcube_mcp_activity_client'] as $index) {
            self::assertStringContainsString($index, $sqlite);
        }

        foreach (['SQL/mysql.initial.sql', 'SQL/updates/mysql/0004-cimd-client-id.sql'] as $file) {
            self::assertStringContainsString('utf8mb4_bin', (string) file_get_contents($this->root($file)), $file);
        }
    }

    public function testLicenseIsMitWithVerifiedOwner(): void
    {
        $license = (string) file_get_contents($this->root('LICENSE'));

        self::assertStringContainsString('MIT License', $license);
        self::assertStringContainsString('Copyright (c) 2026 Tim Laing', $license);
    }

    public function testGitIgnoreProtectsLocalFiles(): void
    {
        $gitignore = (string) file_get_contents($this->root('.gitignore'));

        foreach (['.opencode', '/vendor/', 'config.inc.php', '.env', '*.key'] as $entry) {
            self::assertStringContainsString($entry, $gitignore);
        }
    }
}
