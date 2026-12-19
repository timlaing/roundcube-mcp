<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RuntimeException;

/**
 * Folder listing and management with grant and hidden-folder policy.
 *
 * Scaffold placeholder for roadmap R07 (reads) and R10 (writes).
 */
final class FolderService
{
    /**
     * @throws RuntimeException Always, until R07 implements folder reads.
     */
    public function listFolders(): never
    {
        throw new RuntimeException('Not implemented: folder listing arrives in roadmap R07.');
    }
}
