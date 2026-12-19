<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use RuntimeException;

/**
 * MCP server request boundary.
 *
 * Scaffold placeholder for roadmap R04. The real transport replaces this
 * stub once R03 validates the architecture.
 */
final class Server
{
    /**
     * @throws RuntimeException Always, until R04 implements the transport.
     */
    public function handle(): never
    {
        throw new RuntimeException('Not implemented: MCP transport arrives in roadmap R04.');
    }
}
