<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use RoundcubeMcp\Storage\Repository;

final class ClientRepository implements ClientRepositoryInterface
{
    public function __construct(private readonly Repository $repository)
    {
    }

    public function getClientEntity(string $clientIdentifier): ?\League\OAuth2\Server\Entities\ClientEntityInterface
    {
        return $this->repository->getClientEntity($clientIdentifier);
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        return $this->repository->validateClient($clientIdentifier, $clientSecret, $grantType);
    }
}
