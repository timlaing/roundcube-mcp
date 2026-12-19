<?php

declare(strict_types=1);

namespace RoundcubeMcp\Auth;

use RuntimeException;

/**
 * Central scope, folder and account policy enforcement.
 *
 * Scaffold placeholder for roadmap R05. Every tool action must pass through
 * this boundary once implemented.
 */
final class GrantPolicy
{
    /**
     * @throws RuntimeException Always, until R05 implements the policy.
     */
    public function check(): never
    {
        throw new RuntimeException('Not implemented: grant policy arrives in roadmap R05.');
    }
}
