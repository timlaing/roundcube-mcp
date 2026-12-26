<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;

/**
 * Attachment metadata, bounded text extraction and authenticated download
 * (roadmap R08).
 *
 * Never fetches external content, expands archives, executes HTML or accepts
 * arbitrary filesystem paths.
 */
final class AttachmentService
{
    private const DEFAULT_TEXT_TYPES = ['text/plain', 'text/csv'];

    public function __construct(
        private readonly AttachmentBackend $backend,
        private readonly GrantPolicy $policy,
        private readonly Config $config,
    ) {
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return list<array{part_id: string, filename: string, mime_type: string, size: int}>
     */
    public function listAttachments(
        string $messageId,
        array $scopes,
        array $allowed,
        array $hidden
    ): array {
        if (
            !$this->config->allowAttachments()
            || !$this->policy->scopesGranted($scopes, ['mail.read'])
            || $this->folderFromId($messageId) === null
            || !$this->policy->folderAllowed($this->folderFromId($messageId), $allowed, $hidden)
        ) {
            return [];
        }

        $max = $this->maxAttachmentBytes();
        $out = [];
        foreach ($this->backend->listAttachments($messageId) as $part) {
            if ($part['size'] > $max) {
                continue;
            }
            $out[] = [
                'part_id' => $part['part_id'],
                'filename' => basename(str_replace('\\', '/', $part['filename'])),
                'mime_type' => strtolower($part['mime_type']),
                'size' => $part['size'],
            ];
        }

        return $out;
    }

    /**
     * Extract bounded plain text from allowlisted text types only.
     *
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array{text: string, truncated: bool}|null
     */
    public function extractText(
        string $messageId,
        string $partId,
        array $scopes,
        array $allowed,
        array $hidden
    ): ?array {
        $part = $this->readAuthorizedPart($messageId, $partId, $scopes, $allowed, $hidden);
        if ($part === null || !in_array($part['mime_type'], self::DEFAULT_TEXT_TYPES, true)) {
            return null;
        }

        $limit = $this->config->intValue('max_attachment_text_bytes', 131072, 1024, 1048576);
        $text = mb_substr($part['content'], 0, $limit);
        // Strip control characters except tab/newline; never emit active HTML.
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';

        return ['text' => $text, 'truncated' => strlen($part['content']) > $limit];
    }

    /**
     * Authorized download returning sanitized attachment bytes.
     *
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array{content: string, filename: string, mime_type: string}|null
     */
    public function download(
        string $messageId,
        string $partId,
        array $scopes,
        array $allowed,
        array $hidden
    ): ?array {
        $part = $this->readAuthorizedPart($messageId, $partId, $scopes, $allowed, $hidden);
        if ($part === null) {
            return null;
        }

        $meta = null;
        foreach ($this->backend->listAttachments($messageId) as $candidate) {
            if ($candidate['part_id'] === $partId) {
                $meta = $candidate;
                break;
            }
        }

        if ($meta === null) {
            return null;
        }

        return [
            'content' => $part['content'],
            'filename' => basename(str_replace('\\', '/', $meta['filename'])),
            'mime_type' => strtolower($meta['mime_type']),
        ];
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array{content: string, mime_type: string}|null
     */
    private function readAuthorizedPart(
        string $messageId,
        string $partId,
        array $scopes,
        array $allowed,
        array $hidden
    ): ?array {
        if (
            !$this->config->allowAttachments()
            || $partId === ''
            || !$this->policy->scopesGranted($scopes, ['mail.read'])
        ) {
            return null;
        }

        $folder = $this->folderFromId($messageId);
        if ($folder === null || !$this->policy->folderAllowed($folder, $allowed, $hidden)) {
            return null;
        }

        return $this->backend->readPart($messageId, $partId, $this->maxAttachmentBytes());
    }

    private function maxAttachmentBytes(): int
    {
        return $this->config->intValue('max_attachment_bytes', 5242880, 1024, 52428800);
    }

    private function folderFromId(string $messageId): ?string
    {
        $parts = explode(':', $messageId);
        if (count($parts) !== 3) {
            return null;
        }

        $folder = base64_decode(strtr($parts[0], '-_', '+/'), true);

        return is_string($folder) && $folder !== '' ? $folder : null;
    }
}
