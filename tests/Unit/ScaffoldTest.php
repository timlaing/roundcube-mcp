<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Smoke test for the repository scaffold (roadmap R00).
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
            'mcp.php', '.htaccess', 'src/Config.php', 'src/Storage/Migrations.php',
            'src/Storage/MigrationException.php',
            'dev/rc-probe.php', 'stubs/rcmail_utils.stub.php', 'stubs/rcube_db.stub.php',
            'tests/Unit/ConfigTest.php',
            'tests/bootstrap.php', 'tests/Unit/ScaffoldTest.php',
            'dev/compose.yml', 'dev/README.md', 'dev/fixtures/README.md',
            'scripts/check.sh', 'scripts/test-integration.sh', 'scripts/package.sh',
            'scripts/release-verify.sh', 'scripts/bootstrap-roadmap.sh', 'scripts/check-roadmap.py',
            'docs/index.md', 'docs/installation.md', 'docs/configuration.md', 'docs/usage.md',
            'docs/clients/codex.md', 'docs/clients/opencode.md', 'docs/clients/other.md',
            'docs/tools.md', 'docs/security.md', 'docs/privacy.md',
            'docs/troubleshooting.md', 'docs/upgrading.md', 'docs/release-notes.md',
            'docs/roadmap.md', 'docs/development/architecture.md',
            'docs/development/contributing.md', 'docs/development/testing.md',
            'docs/development/releasing.md', 'docs/development/implementation-plan.md',
        ];

        return array_map(static fn (string $path): array => [$path], $paths);
    }

    #[DataProvider('scaffoldPaths')]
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
        self::assertSame([], $config['roundcube_mcp_default_folders']);
        self::assertSame([], $config['roundcube_mcp_trusted_proxies']);

        foreach (array_keys($config) as $key) {
            self::assertStringStartsWith('roundcube_mcp_', (string) $key);
        }
    }

    /**
     * @return list<array{class-string, string, string}>
     */
    public static function placeholderServices(): array
    {
        return [
            [\RoundcubeMcp\Mcp\Server::class, 'handle', 'R04'],
            [\RoundcubeMcp\Mcp\Tools::class, 'call', 'R04'],
            [\RoundcubeMcp\Auth\Authorization::class, 'authorize', 'R04'],
            [\RoundcubeMcp\Auth\GrantPolicy::class, 'check', 'R05'],
            [\RoundcubeMcp\Auth\Credentials::class, 'decrypt', 'R05'],
            [\RoundcubeMcp\Storage\Repository::class, 'get', 'R04'],
            [\RoundcubeMcp\Mail\MailService::class, 'listMessages', 'R07'],
            [\RoundcubeMcp\Mail\AttachmentService::class, 'download', 'R08'],
            [\RoundcubeMcp\Mail\DraftService::class, 'createDraft', 'R09'],
            [\RoundcubeMcp\Mail\FolderService::class, 'listFolders', 'R07'],
            [\RoundcubeMcp\Contacts\ContactService::class, 'listContacts', 'R11'],
            [\RoundcubeMcp\Settings\SettingsController::class, 'render', 'R06'],
            [\RoundcubeMcp\Audit\Activity::class, 'record', 'R06'],
        ];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('placeholderServices')]
    public function testPlaceholderFailsClosed(string $class, string $method, string $roadmap): void
    {
        self::assertTrue(class_exists($class), "{$class} must autoload");

        $service = new $class();

        try {
            $service->{$method}();
            self::fail("{$class}::{$method}() must throw until {$roadmap} is implemented");
        } catch (RuntimeException $exception) {
            self::assertMatchesRegularExpression('/roadmap R\d\d/', $exception->getMessage());
            self::assertStringContainsString($roadmap, $exception->getMessage());
        }
    }

    public function testSqlSchemaFilesStayScaffoldSafe(): void
    {
        foreach (['SQL/mysql.initial.sql', 'SQL/pgsql.initial.sql', 'SQL/sqlite.initial.sql'] as $file) {
            $sql = (string) file_get_contents($this->root($file));

            self::assertStringContainsString('roundcube_mcp_schema', $sql, $file);
            self::assertStringNotContainsString('DROP', strtoupper($sql), $file);
            self::assertStringNotContainsString('roundcube_mcp_grants', $sql, $file);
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
