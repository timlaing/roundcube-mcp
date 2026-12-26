<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use RoundcubeMcp\Storage\Repository;

final class AuthCodeRepository implements AuthCodeRepositoryInterface
{
    public function __construct(private readonly Repository $repository)
    {
    }

    public function getNewAuthCode(): \League\OAuth2\Server\Entities\AuthCodeEntityInterface
    {
        return $this->repository->getNewAuthCode();
    }

    public function persistNewAuthCode(\League\OAuth2\Server\Entities\AuthCodeEntityInterface $authCodeEntity): void
    {
        $this->repository->persistNewAuthCode($authCodeEntity);
    }

    public function revokeAuthCode(string $codeId): void
    {
        $this->repository->revokeAuthCode($codeId);
    }

    public function isAuthCodeRevoked(string $codeId): bool
    {
        return $this->repository->isAuthCodeRevoked($codeId);
    }
}
