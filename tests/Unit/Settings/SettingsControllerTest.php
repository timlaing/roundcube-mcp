<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Audit\Activity;
use RoundcubeMcp\Auth\Credentials;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Settings\SettingsController;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class SettingsControllerTest extends TestCase
{
    public function testRenderEscapeCsrfConsentAndRevocation(): void
    {
        \rcube_db::$state = new FakeDbState();
        $keyFile = tempnam(sys_get_temp_dir(), 'rcmcp-key');
        file_put_contents($keyFile, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));

        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $config = Config::fromArray(['roundcube_mcp_credential_key_file' => $keyFile]);
        $credentials = new Credentials($repo, $config);
        $activity = new Activity($repo);
        $controller = new SettingsController($repo, $credentials, $activity, $config);

        self::assertSame('', $controller->render('', 'synthetic-csrf'));
        $html = $controller->render('1', 'synthetic-csrf');
        self::assertStringContainsString('No connected apps.', $html);
        self::assertStringContainsString('synthetic-csrf', $html);

        self::assertFalse($controller->handle(['_token' => 'bad', 'rcmcp_action' => 'revoke_all'], '1', 'synthetic-csrf'));
        self::assertFalse($controller->handle(['_token' => 'synthetic-csrf'], '1', 'synthetic-csrf'));
        self::assertFalse($controller->handle(['_token' => 'synthetic-csrf', 'rcmcp_action' => 'unknown'], '1', 'synthetic-csrf'));

        self::assertTrue($controller->approveConsent('1', '<b>codex</b>', ['mail.read', 'unknown'], new GrantPolicy()));
        $html = $controller->render('1', 'synthetic-csrf');
        self::assertStringContainsString('&lt;b&gt;codex&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>codex</b>', $html);

        self::assertTrue($controller->handle([
            '_token' => 'synthetic-csrf',
            'rcmcp_action' => 'enroll',
            'backend_user' => 'alice@example.test',
            'backend_secret' => 'backend-pw',
        ], '1', 'synthetic-csrf'));
        self::assertTrue($credentials->hasCredential('1'));

        self::assertTrue($controller->handle([
            '_token' => 'synthetic-csrf',
            'rcmcp_action' => 'revoke',
            'client_id' => '<b>codex</b>',
        ], '1', 'synthetic-csrf'));
        self::assertSame([], $repo->getGrants('1'));

        self::assertTrue($controller->handle(['_token' => 'synthetic-csrf', 'rcmcp_action' => 'revoke_all'], '1', 'synthetic-csrf'));
        self::assertNotEmpty($activity->recent('1'));
        @unlink($keyFile);
    }
}
