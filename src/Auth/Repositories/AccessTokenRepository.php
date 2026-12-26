<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use RoundcubeMcp\Storage\Repository;

final class AccessTokenRepository implements AccessTokenRepositoryInterface
{
    public function __construct(private readonly Repository $repository)
    {
    }

    public function getNewToken(
        \League\OAuth2\Server\Entities\ClientEntityInterface $clientEntity,
        array $scopes,
        ?string $userIdentifier = null
    ): \League\OAuth2\Server\Entities\AccessTokenEntityInterface {
        return $this->repository->getNewToken($clientEntity, $scopes, $userIdentifier);
    }

    public function persistNewAccessToken(
        \League\OAuth2\Server\Entities\AccessTokenEntityInterface $accessTokenEntity
    ): void {
        $this->repository->persistNewAccessToken($accessTokenEntity);
    }

    public function revokeAccessToken(string $tokenId): void
    {
        $this->repository->revokeAccessToken($tokenId);
    }

    public function isAccessTokenRevoked(string $tokenId): bool
    {
        return $this->repository->isAccessTokenRevoked($tokenId);
    }
}
