<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;
use RoundcubeMcp\Storage\Repository;

final class ScopeRepository implements ScopeRepositoryInterface
{
    public function __construct(private readonly Repository $repository)
    {
    }

    public function getScopeEntityByIdentifier(string $identifier): ?\League\OAuth2\Server\Entities\ScopeEntityInterface
    {
        return $this->repository->getScopeEntityByIdentifier($identifier);
    }

    public function finalizeScopes(
        array $scopes,
        string $grantType,
        ClientEntityInterface $clientEntity,
        ?string $userIdentifier = null,
        ?string $authCodeId = null
    ): array {
        return $this->repository->finalizeScopes($scopes, $grantType, $clientEntity, $userIdentifier, $authCodeId);
    }
}
