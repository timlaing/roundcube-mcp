<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;
use RoundcubeMcp\Auth\Entities\AccessToken as ResourceAccessToken;

final class ResourceRefreshTokenGrant extends RefreshTokenGrant
{
    private string $resource = '';

    public function setResource(string $resource): void
    {
        $this->resource = trim($resource);
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        \DateInterval $accessTokenTTL
    ): ResponseTypeInterface {
        $candidate = $this->getRequestParameter('resource', $request);
        (new ResourceBinding($this->resource))->assertMatches($candidate);

        return parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
    }

    protected function validateOldRefreshToken(ServerRequestInterface $request, string $clientId): array
    {
        $data = parent::validateOldRefreshToken($request, $clientId);

        if ($this->resource !== '') {
            $bound = isset($data['resource']) && is_string($data['resource'])
                ? trim($data['resource'])
                : '';
            if ($bound !== $this->resource) {
                throw new OAuthServerException(
                    'The refresh token is not valid for this resource.',
                    0,
                    'invalid_target'
                );
            }
        }

        return $data;
    }

    protected function issueAccessToken(
        \DateInterval $accessTokenTTL,
        \League\OAuth2\Server\Entities\ClientEntityInterface $client,
        ?string $userIdentifier,
        array $scopes = []
    ): \League\OAuth2\Server\Entities\AccessTokenEntityInterface {
        $token = parent::issueAccessToken($accessTokenTTL, $client, $userIdentifier, $scopes);
        if ($token instanceof ResourceAccessToken) {
            $token->setResource($this->resource);
        }

        return $token;
    }
}
