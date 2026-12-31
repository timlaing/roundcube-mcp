<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\RequestTypes\AuthorizationRequestInterface;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;
use RoundcubeMcp\Auth\Entities\AccessToken as ResourceAccessToken;
use RoundcubeMcp\Auth\Entities\User;

final class ResourceAuthCodeGrant extends AuthCodeGrant
{
    private string $resource = '';
    private \DateInterval $authCodeTtl;

    public function __construct(
        \League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface $authCodeRepository,
        \League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface $refreshTokenRepository,
        \DateInterval $authCodeTTL
    ) {
        parent::__construct($authCodeRepository, $refreshTokenRepository, $authCodeTTL);
        $this->authCodeTtl = $authCodeTTL;
    }

    public function setResource(string $resource): void
    {
        $this->resource = trim($resource);
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    public function validateAuthorizationRequest(ServerRequestInterface $request): AuthorizationRequestInterface
    {
        $candidate = $this->getQueryStringParameter('resource', $request);
        (new ResourceBinding($this->resource))->assertMatches($candidate);

        return parent::validateAuthorizationRequest($request);
    }

    public function completeAuthorizationRequest(AuthorizationRequestInterface $r): ResponseTypeInterface
    {
        if ($r->getUser() instanceof \League\OAuth2\Server\Entities\UserEntityInterface === false) {
            throw new \LogicException('An instance of UserEntityInterface should be set on the AuthorizationRequest');
        }

        $finalRedirectUri = $r->getRedirectUri()
            ?? $this->getClientRedirectUri($r->getClient());

        if ($r->isAuthorizationApproved() === true) {
            $authCode = $this->issueAuthCode(
                $this->authCodeTtl,
                $r->getClient(),
                $r->getUser()->getIdentifier(),
                $r->getRedirectUri(),
                $r->getScopes()
            );

            $payload = [
                'client_id' => $authCode->getClient()->getIdentifier(),
                'redirect_uri' => $authCode->getRedirectUri(),
                'auth_code_id' => $authCode->getIdentifier(),
                'scopes' => $authCode->getScopes(),
                'user_id' => $authCode->getUserIdentifier(),
                'expire_time' => (new \DateTimeImmutable())->add($this->authCodeTtl)->getTimestamp(),
                'code_challenge' => $r->getCodeChallenge(),
                'code_challenge_method' => $r->getCodeChallengeMethod(),
            ];

            if ($this->resource !== '') {
                $payload['resource'] = $this->resource;
            }

            $jsonPayload = json_encode($payload);
            if ($jsonPayload === false) {
                throw new \LogicException(
                    'An error was encountered when JSON encoding the authorization request response'
                );
            }

            $response = new \League\OAuth2\Server\ResponseTypes\RedirectResponse();
            $response->setRedirectUri(
                $this->makeRedirectUri(
                    $finalRedirectUri,
                    [
                        'code' => $this->encrypt($jsonPayload),
                        'state' => $r->getState(),
                    ]
                )
            );

            return $response;
        }

        throw OAuthServerException::accessDenied(
            'The user denied the request',
            $this->makeRedirectUri(
                $finalRedirectUri,
                [
                    'state' => $r->getState(),
                ]
            )
        );
    }

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        \DateInterval $accessTokenTTL
    ): ResponseTypeInterface {
        $candidate = $this->getRequestParameter('resource', $request);
        (new ResourceBinding($this->resource))->assertMatches($candidate);

        $client = $this->validateClient($request);

        $encryptedAuthCode = $this->getRequestParameter('code', $request);
        if ($encryptedAuthCode === null) {
            throw OAuthServerException::invalidRequest('code');
        }

        try {
            $authCodePayload = json_decode($this->decrypt($encryptedAuthCode));

            $this->validateAuthCodePayload($authCodePayload, $client, $request);
            $this->assertResourceBinding($authCodePayload);

            $scopes = $this->scopeRepository->finalizeScopes(
                $this->validateScopes($authCodePayload->scopes),
                $this->getIdentifier(),
                $client,
                $authCodePayload->user_id,
                $authCodePayload->auth_code_id
            );
        } catch (\InvalidArgumentException $e) {
            throw OAuthServerException::invalidGrant('Cannot validate the provided authorization code');
        } catch (\LogicException $e) {
            throw OAuthServerException::invalidRequest('code', 'Issue decrypting the authorization code', $e);
        }

        $codeVerifier = $this->getRequestParameter('code_verifier', $request);

        if (!isset($authCodePayload->code_challenge) && $codeVerifier !== null) {
            throw OAuthServerException::invalidRequest(
                'code_challenge',
                'code_verifier received when no code_challenge is present'
            );
        }

        if (isset($authCodePayload->code_challenge)) {
            $this->validateCodeChallenge($authCodePayload, $codeVerifier);
        }

        $accessToken = $this->issueAccessToken($accessTokenTTL, $client, $authCodePayload->user_id, $scopes);
        if ($accessToken instanceof ResourceAccessToken) {
            $accessToken->setResource($this->resource);
        }
        $this->getEmitter()->emit(new \League\OAuth2\Server\RequestAccessTokenEvent(
            \League\OAuth2\Server\RequestEvent::ACCESS_TOKEN_ISSUED,
            $request,
            $accessToken
        ));
        $responseType->setAccessToken($accessToken);

        $refreshToken = $this->issueRefreshToken($accessToken);
        if ($refreshToken !== null) {
            $this->getEmitter()->emit(new \League\OAuth2\Server\RequestRefreshTokenEvent(
                \League\OAuth2\Server\RequestEvent::REFRESH_TOKEN_ISSUED,
                $request,
                $refreshToken
            ));
            $responseType->setRefreshToken($refreshToken);
        }

        $this->authCodeRepository->revokeAuthCode($authCodePayload->auth_code_id);

        return $responseType;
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


    /**
     * @param \stdClass $authCodePayload
     */
    private function validateAuthCodePayload(
        object $authCodePayload,
        \League\OAuth2\Server\Entities\ClientEntityInterface $client,
        ServerRequestInterface $request
    ): void {
        if (!property_exists($authCodePayload, 'auth_code_id')) {
            throw OAuthServerException::invalidRequest('code', 'Authorization code malformed');
        }
        if (time() > $authCodePayload->expire_time) {
            throw OAuthServerException::invalidGrant('Authorization code has expired');
        }
        if ($this->authCodeRepository->isAuthCodeRevoked($authCodePayload->auth_code_id) === true) {
            throw OAuthServerException::invalidGrant('Authorization code has been revoked');
        }
        if ($authCodePayload->client_id !== $client->getIdentifier()) {
            throw OAuthServerException::invalidRequest('code', 'Authorization code was not issued to this client');
        }
        $redirectUri = $this->getRequestParameter('redirect_uri', $request);
        if ($authCodePayload->redirect_uri !== null && $redirectUri === null) {
            throw OAuthServerException::invalidRequest('redirect_uri');
        }
        if ($redirectUri !== null && $authCodePayload->redirect_uri !== $redirectUri) {
            throw OAuthServerException::invalidRequest('redirect_uri', 'Invalid redirect URI');
        }
    }

    private function assertResourceBinding(object $authCodePayload): void
    {
        if ($this->resource === '') {
            return;
        }
        $bound = property_exists($authCodePayload, 'resource')
            ? trim((string) $authCodePayload->resource)
            : '';
        if ($bound !== $this->resource) {
            throw OAuthServerException::invalidGrant('Authorization code is not valid for this resource');
        }
    }

    private function validateCodeChallenge(object $authCodePayload, ?string $codeVerifier): void
    {
        if ($codeVerifier === null) {
            throw OAuthServerException::invalidRequest('code_verifier');
        }

        if (preg_match('/^[A-Za-z0-9-._~]{43,128}$/', $codeVerifier) !== 1) {
            throw OAuthServerException::invalidRequest(
                'code_verifier',
                'Code Verifier must follow the specifications of RFC-7636.'
            );
        }

        if (property_exists($authCodePayload, 'code_challenge_method')) {
            $verifiers = [];
            if (in_array('sha256', hash_algos(), true)) {
                $s256 = new \League\OAuth2\Server\CodeChallengeVerifiers\S256Verifier();
                $verifiers[$s256->getMethod()] = $s256;
            }
            $plain = new \League\OAuth2\Server\CodeChallengeVerifiers\PlainVerifier();
            $verifiers[$plain->getMethod()] = $plain;

            if (isset($verifiers[$authCodePayload->code_challenge_method])) {
                $codeChallengeVerifier = $verifiers[$authCodePayload->code_challenge_method];

                if (
                    !property_exists($authCodePayload, 'code_challenge')
                    || !isset($authCodePayload->code_challenge)
                    || $codeChallengeVerifier->verifyCodeChallenge(
                        $codeVerifier,
                        $authCodePayload->code_challenge
                    ) === false
                ) {
                    throw OAuthServerException::invalidGrant('Failed to verify `code_verifier`.');
                }
            } else {
                throw OAuthServerException::serverError(
                    sprintf('Unsupported code challenge method `%s`', $authCodePayload->code_challenge_method)
                );
            }
        }
    }
}
