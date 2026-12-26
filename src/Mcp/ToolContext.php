<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

/**
 * Authorized per-request context derived from a validated OAuth grant.
 */
final class ToolContext
{
    /**
     * @param list<string> $scopes
     * @param list<string> $allowedFolders
     * @param list<string> $hiddenFolders
     */
    public function __construct(
        public readonly string $userId,
        public readonly array $scopes,
        public readonly array $allowedFolders,
        public readonly array $hiddenFolders,
    ) {
    }
}
