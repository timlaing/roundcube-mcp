<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Repositories;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use RoundcubeMcp\Auth\ClientIdMetadata;
use RoundcubeMcp\Storage\Repository;

/**
 * Resolves OAuth clients from the database first, then via CIMD fallback.
 *
 * Both authorization and token exchange use this same seam so a CIMD client is
 * resolved consistently without persisting a client row.
 */
final class ClientRepository implements ClientRepositoryInterface
{
    public function __construct(
        private readonly Repository $repository,
        private readonly ?ClientIdMetadata $cimd = null,
    ) {
    }

    public function getClientEntity(string $clientIdentifier): ?ClientEntityInterface
    {
        $client = $this->repository->getClientEntity($clientIdentifier);
        if ($client !== null) {
            return $client;
        }

        return $this->cimd?->resolve($clientIdentifier);
    }

    public function validateClient(string $clientIdentifier, ?string $clientSecret, ?string $grantType): bool
    {
        $client = $this->getClientEntity($clientIdentifier);
        if ($client === null || $grantType === '') {
            return false;
        }

        // Confidential clients remain database-only and must prove their secret.
        if ($client->isConfidential()) {
            return $this->repository->validateClient($clientIdentifier, $clientSecret, $grantType);
        }

        return true;
    }
}
