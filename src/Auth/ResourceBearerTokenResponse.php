<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use Psr\Http\Message\ResponseInterface as PsrResponse;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use RoundcubeMcp\Auth\Entities\AccessToken as ResourceAccessToken;

/**
 * Bearer token response that binds the refresh token payload to the configured
 * MCP resource (RFC 8707).
 */
final class ResourceBearerTokenResponse extends BearerTokenResponse
{
    public function generateHttpResponse(PsrResponse $response): PsrResponse
    {
        $expireDateTime = $this->accessToken->getExpiryDateTime()->getTimestamp();

        $responseParams = [
            'token_type' => 'Bearer',
            'expires_in' => $expireDateTime - time(),
            'access_token' => $this->accessToken->toString(),
        ];

        if (isset($this->refreshToken)) {
            $resource = '';
            if ($this->accessToken instanceof ResourceAccessToken) {
                $resource = (string) ($this->accessToken->getResource() ?? '');
            }

            $refreshTokenPayload = json_encode([
                'client_id' => $this->accessToken->getClient()->getIdentifier(),
                'refresh_token_id' => $this->refreshToken->getIdentifier(),
                'access_token_id' => $this->accessToken->getIdentifier(),
                'scopes' => $this->accessToken->getScopes(),
                'user_id' => $this->accessToken->getUserIdentifier(),
                'expire_time' => $this->refreshToken->getExpiryDateTime()->getTimestamp(),
                'resource' => $resource,
            ]);

            if ($refreshTokenPayload === false) {
                throw new \LogicException('Error encountered JSON encoding the refresh token payload');
            }

            $responseParams['refresh_token'] = $this->encrypt($refreshTokenPayload);
        }

        $responseParams = json_encode(array_merge($this->getExtraParams($this->accessToken), $responseParams));

        if ($responseParams === false) {
            throw new \LogicException('Error encountered JSON encoding response parameters');
        }

        $response = $response
            ->withStatus(200)
            ->withHeader('pragma', 'no-cache')
            ->withHeader('cache-control', 'no-store')
            ->withHeader('content-type', 'application/json; charset=UTF-8');

        $response->getBody()->write($responseParams);

        return $response;
    }
}
