<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\UserRepositoryInterface;
use RoundcubeMcp\Storage\Repository;

final class UserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly Repository $repository)
    {
    }

    public function getUserEntityByUserCredentials(
        string $username,
        string $password,
        string $grantType,
        ClientEntityInterface $clientEntity
    ): ?\League\OAuth2\Server\Entities\UserEntityInterface {
        return $this->repository->getUserEntityByUserCredentials($username, $password, $grantType, $clientEntity);
    }
}
