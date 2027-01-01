<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Storage;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\Entities\AccessToken;
use RoundcubeMcp\Auth\Entities\AuthCode;
use RoundcubeMcp\Auth\Entities\Client;
use RoundcubeMcp\Auth\Entities\RefreshToken;
use RoundcubeMcp\Auth\Entities\Scope;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;


final class RepositoryTest extends TestCase
{
    private Repository $repo;
    private \rcube_db $db;
    private FakeDbState $state;

    protected function setUp(): void
    {
        $this->state = new FakeDbState();
        \rcube_db::$state = $this->state;
        $this->db = new \rcube_db();
        $this->repo = new Repository(static fn (): \rcube_db => new \rcube_db());
    }

    public function testClientUpsertLookupAndSecretValidation(): void
    {
        self::assertNull($this->repo->getClientEntity('codex'));
        self::assertFalse($this->repo->validateClient('codex', null, 'authorization_code'));

        $hash = password_hash('s3cret', PASSWORD_DEFAULT);
        $this->repo->upsertClient('codex', 'Codex', 'http://127.0.0.1:8765/callback', true, $hash);

        $client = $this->repo->getClientEntity('codex');
        self::assertInstanceOf(Client::class, $client);
        self::assertTrue($client->isConfidential());
        self::assertTrue($this->repo->validateClient('codex', 's3cret', 'authorization_code'));
        self::assertFalse($this->repo->validateClient('codex', 'wrong', 'authorization_code'));

        $this->repo->upsertClient('codex', 'Codex 2', 'http://127.0.0.1:8765/callback', false, null);
        self::assertTrue($this->repo->validateClient('codex', null, 'authorization_code'));
        self::assertSame('Codex 2', $this->repo->getClientEntity('codex')?->getName());
    }

    public function testScopesAndUnsupportedPasswordGrant(): void
    {
        self::assertInstanceOf(Scope::class, $this->repo->getScopeEntityByIdentifier('mail.read'));
        foreach (['calendar.read', 'calendar.write', 'contacts.directory.read'] as $scope) {
            self::assertInstanceOf(Scope::class, $this->repo->getScopeEntityByIdentifier($scope));
        }
        self::assertNull($this->repo->getScopeEntityByIdentifier('unknown.scope'));

        $client = new Client();
        $client->setIdentifier('codex');
        $scope = $this->repo->getScopeEntityByIdentifier('mail.read');
        self::assertNotNull($scope);
        self::assertCount(1, $this->repo->finalizeScopes([$scope], 'authorization_code', $client, '1', 'abc'));
        self::assertSame([], $this->repo->finalizeScopes([$scope], '', $client));
        self::assertNull($this->repo->getUserEntityByUserCredentials('alice', 'pw', 'password', $client));
    }

    public function testAccessTokenAuthCodeAndRefreshTokenLifecycle(): void
    {
        $client = new Client();
        $client->setIdentifier('codex');
        $client->setNameValue('Codex');
        $client->setRedirectUriValue('http://127.0.0.1:8765/callback');
        $this->repo->upsertClient('codex', 'Codex', 'http://127.0.0.1:8765/callback');

        $scope = new Scope();
        $scope->setIdentifier('mail.read');

        $token = new AccessToken();
        $token->setIdentifier('tok-1');
        $token->setClient($client);
        $token->setUserIdentifier('1');
        $token->setExpiryDateTime(new \DateTimeImmutable('+1 hour'));
        $token->addScope($scope);
        $this->repo->persistNewAccessToken($token);

        self::assertFalse($this->repo->isAccessTokenRevoked('tok-1'));
        self::assertSame('tok-1', $this->repo->getAccessTokenEntity('tok-1')?->getIdentifier());
        $this->repo->revokeAccessToken('tok-1');
        self::assertTrue($this->repo->isAccessTokenRevoked('tok-1'));
        self::assertTrue($this->repo->isAccessTokenRevoked('missing'));

        $code = new AuthCode();
        $code->setIdentifier('code-1');
        $code->setClient($client);
        $code->setUserIdentifier('1');
        $code->setRedirectUri('http://127.0.0.1:8765/callback');
        $code->setExpiryDateTime(new \DateTimeImmutable('+2 minutes'));
        $code->addScope($scope);
        $this->repo->persistNewAuthCode($code);
        self::assertFalse($this->repo->isAuthCodeRevoked('code-1'));
        self::assertSame('code-1', $this->repo->getAuthCodeEntity('code-1')?->getIdentifier());
        $this->repo->revokeAuthCode('code-1');
        self::assertTrue($this->repo->isAuthCodeRevoked('code-1'));
        self::assertNull($this->repo->getAuthCodeEntity('code-1'));

        $refresh = new RefreshToken();
        $refresh->setIdentifier('ref-1');
        $refresh->setAccessToken($token);
        $refresh->setExpiryDateTime(new \DateTimeImmutable('+30 days'));
        $this->repo->persistNewRefreshToken($refresh);
        self::assertFalse($this->repo->isRefreshTokenRevoked('ref-1'));
        $this->repo->revokeRefreshToken('ref-1');
        self::assertTrue($this->repo->isRefreshTokenRevoked('ref-1'));
    }

    public function testGrantsActivityAndRevocation(): void
    {
        $this->repo->createGrant('1', 'codex', ['mail.read'], 'INBOX', 'Private');
        self::assertCount(1, $this->repo->getGrants('1'));
        $this->repo->createGrant('1', 'codex', ['mail.read', 'folders.read'], 'INBOX', '');
        self::assertSame('mail.read folders.read', $this->repo->getGrants('1')[0]['scopes']);

        $this->repo->db()->query(
            'INSERT INTO roundcube_mcp_activity (user_id, client_id, action, outcome, created_at) VALUES (?, ?, ?, ?, ?)',
            '1',
            'codex',
            'mail.send',
            'ok',
            date('Y-m-d H:i:s')
        );
        self::assertSame(1, $this->repo->countRecentActions('1', 'mail.send', 'ok', time() - 3600));
        self::assertSame(0, $this->repo->countRecentActions('2', 'mail.send', 'ok', time() - 3600));

        $this->repo->revokeAccess('1', 'codex');
        self::assertSame([], $this->repo->getGrants('1'));
        $this->repo->createGrant('1', 'codex', ['mail.read']);
        $this->repo->revokeAccess('1');
        self::assertSame([], $this->repo->getGrants('1'));
    }

    public function testClientScopedRevocationHelpersAndRefreshRecord(): void
    {
        $codex = new Client();
        $codex->setIdentifier('codex');
        $other = new Client();
        $other->setIdentifier('other');

        foreach ([$codex, $other] as $index => $client) {
            $access = new AccessToken();
            $access->setIdentifier('at-' . $index);
            $access->setClient($client);
            $access->setUserIdentifier('1');
            $access->setExpiryDateTime(new \DateTimeImmutable('+1 hour'));
            $this->repo->persistNewAccessToken($access);

            $refresh = new RefreshToken();
            $refresh->setIdentifier('rt-' . $index);
            $refresh->setAccessToken($access);
            $refresh->setExpiryDateTime(new \DateTimeImmutable('+30 days'));
            $this->repo->persistNewRefreshToken($refresh);
        }

        self::assertSame(
            ['client_id' => 'codex', 'access_token_id' => 'at-0'],
            $this->repo->getRefreshTokenRecord('rt-0')
        );
        self::assertNull($this->repo->getRefreshTokenRecord('unknown'));

        self::assertTrue($this->repo->revokeAccessTokenForClient('at-0', 'other'));
        self::assertFalse($this->repo->isAccessTokenRevoked('at-0'));
        self::assertTrue($this->repo->revokeAccessTokenForClient('at-0', 'codex'));
        self::assertTrue($this->repo->isAccessTokenRevoked('at-0'));
        self::assertFalse($this->repo->isAccessTokenRevoked('at-1'));

        self::assertTrue($this->repo->revokeRefreshTokensForAccessToken('at-1'));
        self::assertTrue($this->repo->isRefreshTokenRevoked('rt-1'));
        self::assertFalse($this->repo->isRefreshTokenRevoked('rt-0'));

        self::assertTrue($this->repo->revokeRefreshTokenForClient('rt-0', 'other'));
        self::assertFalse($this->repo->isRefreshTokenRevoked('rt-0'));
        self::assertTrue($this->repo->revokeRefreshTokenForClient('rt-0', 'codex'));
        self::assertTrue($this->repo->isRefreshTokenRevoked('rt-0'));
    }

    public function testRevokeAccessInvalidatesPendingAuthCodes(): void
    {
        $client = new Client();
        $client->setIdentifier('codex');
        $code = new AuthCode();
        $code->setIdentifier('code-1');
        $code->setClient($client);
        $code->setUserIdentifier('1');
        $code->setRedirectUri('http://127.0.0.1/callback');
        $code->setExpiryDateTime(new \DateTimeImmutable('+2 minutes'));
        $this->repo->persistNewAuthCode($code);

        self::assertFalse($this->repo->isAuthCodeRevoked('code-1'));
        $this->repo->revokeAccess('1', 'codex');
        self::assertTrue($this->repo->isAuthCodeRevoked('code-1'));
    }

    public function testFailClosedOnDbError(): void
    {
        $broken = new Repository(static function (): \rcube_db {
            $db = new \rcube_db();
            $db->fail = true;

            return $db;
        });

        self::assertNull($broken->getClientEntity('codex'));
        self::assertNull($broken->getRefreshTokenRecord('rt-1'));
        self::assertFalse($broken->revokeAccessTokenForClient('tok-1', 'codex'));
        self::assertFalse($broken->revokeRefreshTokenForClient('rt-1', 'codex'));
        self::assertFalse($broken->revokeRefreshTokensForAccessToken('tok-1'));
        self::assertTrue($broken->isAccessTokenRevoked('tok-1'));
        self::assertSame(PHP_INT_MAX, $broken->countRecentActions('1', 'mail.send', 'ok', 0));
        self::assertSame([], $broken->getGrants('1'));
    }
}
