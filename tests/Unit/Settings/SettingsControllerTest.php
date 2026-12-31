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

        self::assertStringNotContainsString('Enroll backend credential', $html);
        $credentials->storeForClient('1', '<b>codex</b>', 'alice@example.test', 'backend-pw', 'tls://imap.example.test:993');
        self::assertNotNull($credentials->retrieveForClient('1', '<b>codex</b>'));

        self::assertTrue($controller->handle([
            '_token' => 'synthetic-csrf',
            'rcmcp_action' => 'revoke',
            'client_id' => '<b>codex</b>',
        ], '1', 'synthetic-csrf'));
        self::assertSame([], $repo->getGrants('1'));
        self::assertNull($credentials->retrieveForClient('1', '<b>codex</b>'));

        self::assertTrue($controller->handle(['_token' => 'synthetic-csrf', 'rcmcp_action' => 'revoke_all'], '1', 'synthetic-csrf'));
        self::assertNotEmpty($activity->recent('1'));
        @unlink($keyFile);
    }

    public function testRevokeAllInvalidatesTokensAuthCodesGrantsAndBackendCredential(): void
    {
        \rcube_db::$state = new FakeDbState();
        $keyFile = tempnam(sys_get_temp_dir(), 'rcmcp-key');
        file_put_contents($keyFile, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));

        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $config = Config::fromArray(['roundcube_mcp_credential_key_file' => $keyFile]);
        $credentials = new Credentials($repo, $config);
        $controller = new SettingsController($repo, $credentials, new Activity($repo), $config);

        $credentials->store('1', 'alice@example.test', 'backend-pw');
        $credentials->storeForClient('1', 'codex', 'alice@example.test', 'backend-pw', 'tls://imap.example.test:993');
        $credentials->storeForClient('1', 'opencode', 'alice@example.test', 'backend-pw', 'tls://imap.example.test:993');
        $client = new \RoundcubeMcp\Auth\Entities\Client();
        $client->setIdentifier('codex');
        $this->seedTokensAndCode($repo, $client, '1');
        $repo->createGrant('1', 'codex', ['mail.read']);

        self::assertTrue($controller->handle(['_token' => 'synthetic-csrf', 'rcmcp_action' => 'revoke_all'], '1', 'synthetic-csrf'));
        self::assertFalse($credentials->hasCredential('1'));
        self::assertNull($credentials->retrieveForClient('1', 'codex'));
        self::assertNull($credentials->retrieveForClient('1', 'opencode'));
        self::assertTrue($repo->isAccessTokenRevoked('at-1'));
        self::assertTrue($repo->isRefreshTokenRevoked('rt-1'));
        self::assertTrue($repo->isAuthCodeRevoked('code-1'));
        self::assertSame([], $repo->getGrants('1'));
        @unlink($keyFile);
    }

    public function testRevokeSingleClientKeepsOtherClientCredentialsAndTokens(): void
    {
        \rcube_db::$state = new FakeDbState();
        $keyFile = tempnam(sys_get_temp_dir(), 'rcmcp-key');
        file_put_contents($keyFile, base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES)));

        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $config = Config::fromArray(['roundcube_mcp_credential_key_file' => $keyFile]);
        $credentials = new Credentials($repo, $config);
        $controller = new SettingsController($repo, $credentials, new Activity($repo), $config);

        $credentials->storeForClient('1', 'codex', 'alice@example.test', 'backend-pw', 'tls://imap.example.test:993');
        $credentials->storeForClient('1', 'opencode', 'alice@example.test', 'backend-pw', 'tls://imap.example.test:993');
        $first = new \RoundcubeMcp\Auth\Entities\Client();
        $first->setIdentifier('codex');
        $second = new \RoundcubeMcp\Auth\Entities\Client();
        $second->setIdentifier('opencode');
        $this->seedTokensAndCode($repo, $first, '1', 'at-1', 'rt-1', 'code-1');
        $this->seedTokensAndCode($repo, $second, '1', 'at-2', 'rt-2', 'code-2');
        $repo->createGrant('1', 'codex', ['mail.read']);
        $repo->createGrant('1', 'opencode', ['mail.read']);

        self::assertTrue($controller->handle([
            '_token' => 'synthetic-csrf',
            'rcmcp_action' => 'revoke',
            'client_id' => 'codex',
        ], '1', 'synthetic-csrf'));
        self::assertTrue($repo->isAccessTokenRevoked('at-1'));
        self::assertTrue($repo->isRefreshTokenRevoked('rt-1'));
        self::assertTrue($repo->isAuthCodeRevoked('code-1'));
        self::assertFalse($repo->isAccessTokenRevoked('at-2'));
        self::assertFalse($repo->isRefreshTokenRevoked('rt-2'));
        self::assertFalse($repo->isAuthCodeRevoked('code-2'));
        self::assertNull($credentials->retrieveForClient('1', 'codex'));
        self::assertNotNull($credentials->retrieveForClient('1', 'opencode'));
        self::assertSame(['opencode'], array_column($repo->getGrants('1'), 'client_id'));
        @unlink($keyFile);
    }

    private function seedTokensAndCode(
        Repository $repo,
        \RoundcubeMcp\Auth\Entities\Client $client,
        string $userId,
        string $accessId = 'at-1',
        string $refreshId = 'rt-1',
        string $codeId = 'code-1'
    ): void {
        $access = new \RoundcubeMcp\Auth\Entities\AccessToken();
        $access->setIdentifier($accessId);
        $access->setClient($client);
        $access->setUserIdentifier($userId);
        $access->setExpiryDateTime(new \DateTimeImmutable('+1 hour'));
        $repo->persistNewAccessToken($access);

        $refresh = new \RoundcubeMcp\Auth\Entities\RefreshToken();
        $refresh->setIdentifier($refreshId);
        $refresh->setAccessToken($access);
        $refresh->setExpiryDateTime(new \DateTimeImmutable('+30 days'));
        $repo->persistNewRefreshToken($refresh);

        $code = new \RoundcubeMcp\Auth\Entities\AuthCode();
        $code->setIdentifier($codeId);
        $code->setClient($client);
        $code->setUserIdentifier($userId);
        $code->setRedirectUri('http://127.0.0.1/callback');
        $code->setExpiryDateTime(new \DateTimeImmutable('+2 minutes'));
        $repo->persistNewAuthCode($code);
    }
}
