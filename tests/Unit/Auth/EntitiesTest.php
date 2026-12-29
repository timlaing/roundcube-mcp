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

        self::assertNull((new ClientRepository($repo))->getClientEntity('missing'));
        self::assertSame('mail.read', (new ScopeRepository($repo))->getScopeEntityByIdentifier('mail.read')?->getIdentifier());
        self::assertNull((new UserRepository($repo))->getUserEntityByUserCredentials('a', 'b', 'password', $client));
        self::assertNotNull((new AccessTokenRepository($repo))->getNewToken($client, [$scope], '1'));
        self::assertNotNull((new AuthCodeRepository($repo))->getNewAuthCode());
        self::assertNotNull((new RefreshTokenRepository($repo))->getNewRefreshToken());
    }
}
