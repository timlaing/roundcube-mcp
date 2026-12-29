<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\Entities\Client;
use RoundcubeMcp\Auth\Entities\Scope;
use RoundcubeMcp\Auth\Entities\User;
use RoundcubeMcp\Auth\Repositories\AccessTokenRepository;
use RoundcubeMcp\Auth\Repositories\AuthCodeRepository;
use RoundcubeMcp\Auth\Repositories\ClientRepository;
use RoundcubeMcp\Auth\Repositories\RefreshTokenRepository;
use RoundcubeMcp\Auth\Repositories\ScopeRepository;
use RoundcubeMcp\Auth\Repositories\UserRepository;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class EntitiesTest extends TestCase
{
    public function testEntitySettersAndRepositoryWrappers(): void
    {
        \rcube_db::$state = new FakeDbState();
        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());

        $client = new Client();
        $client->setIdentifier('codex');
        $client->setNameValue('Codex');
        $client->setRedirectUriValue('http://127.0.0.1:8765/callback');
        $client->setConfidential(false);
        self::assertSame('codex', $client->getIdentifier());
        self::assertSame('Codex', $client->getName());

        $scope = new Scope();
        $scope->setIdentifier('mail.read');
        self::assertSame('"mail.read"', json_encode($scope));

        $user = new User();
        $user->setIdentifier('1');
        self::assertSame('1', $user->getIdentifier());

        $repo->upsertClient('codex', 'Codex', 'http://127.0.0.1:8765/callback');
        $clientRepo = new ClientRepository($repo);
        $scopeRepo = new ScopeRepository($repo);
        $accessRepo = new AccessTokenRepository($repo);
        $codeRepo = new AuthCodeRepository($repo);
        $refreshRepo = new RefreshTokenRepository($repo);

        self::assertNull($clientRepo->getClientEntity('missing'));
        self::assertTrue($clientRepo->validateClient('codex', null, 'authorization_code'));
        self::assertSame('mail.read', $scopeRepo->getScopeEntityByIdentifier('mail.read')?->getIdentifier());
        self::assertNull($scopeRepo->getScopeEntityByIdentifier('unknown'));
        self::assertSame([$scope], $scopeRepo->finalizeScopes([$scope], 'authorization_code', $client, '1', 'abc'));
        self::assertNull((new UserRepository($repo))->getUserEntityByUserCredentials('a', 'b', 'password', $client));

        $token = $accessRepo->getNewToken($client, [$scope], '1');
        self::assertNotNull($token);
        $token->setIdentifier('tok-1');
        $token->setExpiryDateTime(new \DateTimeImmutable('+1 hour'));
        $accessRepo->persistNewAccessToken($token);
        self::assertFalse($accessRepo->isAccessTokenRevoked($token->getIdentifier()));
        $accessRepo->revokeAccessToken($token->getIdentifier());
        self::assertTrue($accessRepo->isAccessTokenRevoked($token->getIdentifier()));

        $code = $codeRepo->getNewAuthCode();
        self::assertNotNull($code);
        $code->setIdentifier('code-1');
        $code->setClient($client);
        $code->setUserIdentifier('1');
        $code->setRedirectUri('http://127.0.0.1:8765/callback');
        $code->setExpiryDateTime(new \DateTimeImmutable('+2 minutes'));
        $codeRepo->persistNewAuthCode($code);
        self::assertFalse($codeRepo->isAuthCodeRevoked('code-1'));
        $codeRepo->revokeAuthCode('code-1');
        self::assertTrue($codeRepo->isAuthCodeRevoked('code-1'));

        $refresh = $refreshRepo->getNewRefreshToken();
        self::assertNotNull($refresh);
        $refresh->setIdentifier('ref-1');
        $refresh->setAccessToken($token);
        $refresh->setExpiryDateTime(new \DateTimeImmutable('+30 days'));
        $refreshRepo->persistNewRefreshToken($refresh);
        self::assertFalse($refreshRepo->isRefreshTokenRevoked('ref-1'));
        $refreshRepo->revokeRefreshToken('ref-1');
        self::assertTrue($refreshRepo->isRefreshTokenRevoked('ref-1'));
    }
}
