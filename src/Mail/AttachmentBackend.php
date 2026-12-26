<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

/**
 * Narrow attachment boundary for native Roundcube MIME parts (R08).
 */
interface AttachmentBackend
{
    /**
     * @return list<array{part_id: string, filename: string, mime_type: string, size: int}>
     */
    public function listAttachments(string $messageId): array;

    /**
     * @return array{content: string, mime_type: string}|null
     */
    public function readPart(string $messageId, string $partId, int $maxBytes): ?array;
}
