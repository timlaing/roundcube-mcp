<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth\Entities;

use League\OAuth2\Server\Entities\UserEntityInterface;
use League\OAuth2\Server\Entities\Traits\EntityTrait;

final class User implements UserEntityInterface
{
    use EntityTrait;
}
