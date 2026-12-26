<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use RoundcubeMcp\Storage\Repository;

final class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    public function __construct(private readonly Repository $repository)
    {
    }

    public function getNewRefreshToken(): \League\OAuth2\Server\Entities\RefreshTokenEntityInterface
    {
        return $this->repository->getNewRefreshToken();
    }

    public function persistNewRefreshToken(
        \League\OAuth2\Server\Entities\RefreshTokenEntityInterface $refreshTokenEntity
    ): void {
        $this->repository->persistNewRefreshToken($refreshTokenEntity);
    }

    public function revokeRefreshToken(string $tokenId): void
    {
        $this->repository->revokeRefreshToken($tokenId);
    }

    public function isRefreshTokenRevoked(string $tokenId): bool
    {
        return $this->repository->isRefreshTokenRevoked($tokenId);
    }
}
