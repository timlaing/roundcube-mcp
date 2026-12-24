<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Entities;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\ClientTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;

final class Client implements ClientEntityInterface
{
    use EntityTrait;
    use ClientTrait;

    public function setConfidential(bool $value): void
    {
        $this->isConfidential = $value;
    }

    /**
     * @param string|string[] $redirectUri
     */
    public function setRedirectUriValue(string|array $redirectUri): void
    {
        $this->redirectUri = $redirectUri;
    }

    public function setNameValue(string $name): void
    {
        $this->name = $name;
    }
}
