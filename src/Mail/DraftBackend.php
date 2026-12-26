<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

/**
 * Narrow boundary for IMAP drafts, reply/forward headers and SMTP submission
 * through native Roundcube APIs (R09).
 */
interface DraftBackend
{
    /**
     * @param array<string, mixed> $draft
     * @return array{id: string}|null
     */
    public function saveDraft(array $draft): ?array;

    /**
     * @return array<string, mixed>|null
     */
    public function getDraft(string $draftId): ?array;

    /**
     * @param array<string, mixed> $draft
     * @return array{id: string}|null
     */
    public function updateDraft(string $draftId, array $draft): ?array;

    public function sendDraft(string $draftId): bool;
}
