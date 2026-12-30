<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RoundcubeMcp\Config;
use RoundcubeMcp\Storage\Repository;

/**
 * RFC 6749 / RFC 7009 client authentication for the revocation endpoint.
 */
final class RevocationClientAuthentication
{
    private const NO_STORE = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'];

    public function __construct(
        private readonly Repository $repository,
        private readonly Config $config,
    ) {
    }

    /**
     * @param array<string, mixed> $params
     * @return array{error: ResponseInterface|null, clientId: string, secret: string|null}
     */
    public function resolve(ServerRequestInterface $request, array $params): array
    {
        [$basicId, $basicSecret] = $this->basicCredentials($request);
        $hasBasic = $basicId !== null;
        $headerAuth = $request->hasHeader('Authorization');
        $bodyId = is_string($params['client_id'] ?? null) ? $params['client_id'] : null;
        $bodySecret = is_string($params['client_secret'] ?? null) ? $params['client_secret'] : null;

        $error = $this->validateCombination($hasBasic, $headerAuth, $bodyId, $bodySecret, $basicId ?? '');
        if ($error !== null) {
            return ['error' => $error, 'clientId' => '', 'secret' => null];
        }

        $clientId = $basicId ?? $bodyId ?? '';
        $secret = $hasBasic ? $basicSecret : $bodySecret;
        $valid = $clientId !== '' && $this->authenticates($clientId, $secret);

        return [
            'error' => $valid ? null : $this->unauthorized($headerAuth || $hasBasic),
            'clientId' => $clientId,
            'secret' => $secret,
        ];
    }

    private function validateCombination(
        bool $hasBasic,
        bool $headerAuth,
        mixed $bodyId,
        mixed $bodySecret,
        string $basicId
    ): ?ResponseInterface {
        // RFC 6749 section 2.3: a single client authentication method per request.
        if ($headerAuth && !$hasBasic) {
            return $this->unauthorized(true);
        }
        if ($hasBasic && ($bodySecret !== null || ($bodyId !== null && !hash_equals($basicId, $bodyId)))) {
            return $this->unauthorized(true);
        }

        return null;
    }

    private function authenticates(string $clientId, ?string $secret): bool
    {
        $client = $this->repository->getClientEntity($clientId);
        if ($client !== null) {
            return !$client->isConfidential()
                || $this->repository->validateClient($clientId, $secret, 'refresh_token');
        }

        // Public CIMD clients live in metadata documents, not the client table.
        // A signed token already proves the client ID was validated at authorize
        // time, so no network fetch is needed during revocation.
        return $this->config->allowCimd()
            && HttpCimdFetcher::isValidMetadataUrl($clientId)
            && ($secret === null || $secret === '');
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function basicCredentials(ServerRequestInterface $request): array
    {
        $header = $request->getHeaderLine('Authorization');
        if (stripos($header, 'Basic ') === 0) {
            return $this->decodeBasicHeader(substr($header, 6));
        }

        $server = $request->getServerParams();
        $id = $server['PHP_AUTH_USER'] ?? null;
        $secret = $server['PHP_AUTH_PW'] ?? null;
        if (is_string($id) && $id !== '' && is_string($secret)) {
            return [$id, $secret];
        }

        return [null, null];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function decodeBasicHeader(string $encoded): array
    {
        $decoded = base64_decode($encoded, true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return [null, null];
        }

        [$id, $secret] = explode(':', $decoded, 2);

        return $id === '' ? [null, null] : [$id, $secret];
    }

    private function unauthorized(bool $challenge): ResponseInterface
    {
        $headers = self::NO_STORE + ['Content-Type' => 'application/json'];
        if ($challenge) {
            $headers['WWW-Authenticate'] = 'Basic realm="roundcube-mcp"';
        }

        return new Response(401, $headers, (string) json_encode(['error' => 'invalid_client']));
    }
}
