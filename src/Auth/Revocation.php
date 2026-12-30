<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;

/**
 * RFC 7009 token revocation for signed access-token JWTs and encrypted
 * refresh tokens issued by the bundled League OAuth 2.0 server.
 *
 * Client credentials are validated first (RFC 7009 section 2.1). Valid tokens
 * belonging to another client are refused; unknown, expired, malformed or
 * already-revoked tokens always receive an indistinguishable HTTP 200 response
 * (RFC 7009 section 2.2).
 */
final class Revocation
{
    private const NO_STORE = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'];

    private readonly RevocationClientAuthentication $clientAuthentication;
    private readonly RevocationTokens $tokens;

    public function __construct(Repository $repository, Config $config)
    {
        $this->clientAuthentication = new RevocationClientAuthentication($repository, $config);
        $this->tokens = new RevocationTokens($repository, $config);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $params = $this->parameters($request);
        $credentials = $this->clientAuthentication->resolve($request, $params);
        if ($credentials['error'] !== null) {
            return $credentials['error'];
        }

        $token = self::param($params, 'token');
        if ($token === null || $token === '') {
            return $this->error(400, 'invalid_request', false);
        }

        return $this->revoke($token, $credentials['clientId'], self::param($params, 'token_type_hint'));
    }

    private function revoke(string $token, string $clientId, ?string $hint): ResponseInterface
    {
        $outcome = $this->tokens->revokeToken($token, $clientId, $hint);
        if ($outcome === 'foreign') {
            return $this->error(400, 'invalid_grant', false);
        }
        if ($outcome === 'unavailable') {
            return $this->error(503, 'temporarily_unavailable', false);
        }

        return new Response(200, self::NO_STORE, '');
    }

    /**
     * @return array<string, mixed>
     */
    private function parameters(ServerRequestInterface $request): array
    {
        $body = (string) $request->getBody();
        $source = [];
        if (
            $body !== ''
            && str_contains(strtolower($request->getHeaderLine('Content-Type')), 'application/x-www-form-urlencoded')
        ) {
            parse_str($body, $source);
        } else {
            $parsed = $request->getParsedBody();
            if (is_array($parsed)) {
                $source = $parsed;
            } else {
                parse_str($body, $source);
            }
        }

        $params = [];
        foreach ($source as $key => $value) {
            if (is_string($key)) {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function param(array $params, string $name): ?string
    {
        $value = $params[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function error(int $status, string $error, bool $challenge): ResponseInterface
    {
        $headers = self::NO_STORE + ['Content-Type' => 'application/json'];
        if ($challenge) {
            $headers['WWW-Authenticate'] = 'Basic realm="roundcube-mcp"';
        }

        return new Response($status, $headers, (string) json_encode(['error' => $error]));
    }
}
