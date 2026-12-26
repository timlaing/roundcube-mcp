<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

/**
 * MCP tool registry and dispatch (roadmap R04 scaffold; definitions land R07-R11).
 */
final class Tools
{
    /**
     * Harmless connectivity check used to validate transport and auth.
     *
     * @return array<string, mixed>
     */
    public static function ping(): array
    {
        return ['status' => 'ok', 'server' => 'roundcube-mcp'];
    }
}
