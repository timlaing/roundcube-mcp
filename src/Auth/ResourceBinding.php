<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

/**
 * RFC 8707 resource indicator binding helper.
 *
 * The configured MCP resource identifier is the only intended audience for
 * issued tokens. Missing indicators are accepted (default resource); any
 * provided indicator must match exactly.
 */
final class ResourceBinding
{
    public function __construct(private readonly string $resource = '')
    {
    }

    public static function fromDiscovery(DiscoveryMetadata $discovery): self
    {
        return new self($discovery->resource());
    }

    public static function fromConfig(\RoundcubeMcp\Config $config): self
    {
        return self::fromDiscovery(new DiscoveryMetadata($config));
    }

    public function resource(): string
    {
        return $this->resource;
    }

    public function isConfigured(): bool
    {
        return $this->resource !== '';
    }

    public function matches(?string $candidate): bool
    {
        $candidate = is_string($candidate) ? trim($candidate) : '';

        if ($candidate === '') {
            return true;
        }

        return $this->resource !== '' && $candidate === $this->resource;
    }

    /**
     * @throws \League\OAuth2\Server\Exception\OAuthServerException
     */
    public function assertMatches(?string $candidate): void
    {
        if (!$this->matches($candidate)) {
            throw new \League\OAuth2\Server\Exception\OAuthServerException(
                'The requested resource is invalid.',
                0,
                'invalid_target'
            );
        }
    }
}
