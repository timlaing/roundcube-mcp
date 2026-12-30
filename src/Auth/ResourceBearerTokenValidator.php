<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use League\OAuth2\Server\AuthorizationValidators\BearerTokenValidator;
use League\OAuth2\Server\AuthorizationValidators\AuthorizationValidatorInterface;
use League\OAuth2\Server\CryptKeyInterface;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use Lcobucci\JWT\Token\Parser as JwtParser;
use Lcobucci\JWT\Encoding\JoseEncoder;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Bearer token validator that additionally enforces the dedicated `resource`
 * claim, keeping League's aud[0] client identity representation intact.
 */
final class ResourceBearerTokenValidator implements AuthorizationValidatorInterface
{
    private BearerTokenValidator $inner;
    private string $resource;

    public function __construct(
        AccessTokenRepositoryInterface $accessTokenRepository,
        CryptKeyInterface $publicKey,
        string $resource = ''
    ) {
        $this->inner = new BearerTokenValidator($accessTokenRepository);
        $this->inner->setPublicKey($publicKey);
        $this->resource = trim($resource);
    }

    public function setPublicKey(CryptKeyInterface $key): void
    {
        $this->inner->setPublicKey($key);
    }

    public function validateAuthorization(ServerRequestInterface $request): ServerRequestInterface
    {
        $validated = $this->inner->validateAuthorization($request);

        if ($this->resource === '') {
            return $validated;
        }

        $jwt = $this->extractBearerToken($request);
        $claims = null;
        if ($jwt !== '') {
            try {
                $parsed = (new JwtParser(new JoseEncoder()))->parse($jwt);
                $claims = $parsed instanceof \Lcobucci\JWT\Token\Plain
                    ? $parsed->claims()
                    : null;
            } catch (\Throwable $e) {
                $claims = null;
            }
        }

        $tokenResource = '';
        if ($claims !== null) {
            $value = $claims->get('resource');
            if (is_string($value)) {
                $tokenResource = trim($value);
            }
        }

        if ($tokenResource !== $this->resource) {
            throw OAuthServerException::accessDenied('Access token is not valid for this resource');
        }

        return $validated;
    }

    private function extractBearerToken(ServerRequestInterface $request): string
    {
        if (!$request->hasHeader('authorization')) {
            return '';
        }

        $header = $request->getHeader('authorization');

        return trim((string) preg_replace('/^\s*Bearer\s/i', '', (string) ($header[0] ?? '')));
    }
}
