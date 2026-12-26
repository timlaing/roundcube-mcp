<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

/**
 * Native Roundcube MIME part adapter for attachments (R08).
 *
 * Uses PEEK part fetches through rcube_imap::get_message_part(); never fetches
 * external content or expands archives.
 */
final class NativeAttachmentBackend implements AttachmentBackend
{
    public function listAttachments(string $messageId): array
    {
        $ref = $this->parseRef($messageId);
        if ($ref === null) {
            return [];
        }

        $header = $this->storage()->get_message($ref['uid'], $ref['folder']);
        if ($header === null || !isset($header->parts) || !is_array($header->parts)) {
            return [];
        }

        $out = [];
        foreach ($header->parts as $part) {
            if (!is_object($part)) {
                continue;
            }
            $filename = (string) ($part->filename ?? '');
            $mime = strtolower((string) ($part->mimetype ?? ''));
            if ($filename === '' && strtolower((string) ($part->disposition ?? '')) !== 'attachment') {
                continue;
            }
            $out[] = [
                'part_id' => (string) ($part->mime_id ?? ''),
                'filename' => $filename !== '' ? $filename : 'attachment',
                'mime_type' => $mime !== '' ? $mime : 'application/octet-stream',
                'size' => (int) ($part->size ?? 0),
            ];
        }

        return $out;
    }

    public function readPart(string $messageId, string $partId, int $maxBytes): ?array
    {
        $ref = $this->parseRef($messageId);
        if ($ref === null || $partId === '' || ctype_digit($partId) === false) {
            return null;
        }

        $header = $this->storage()->get_message($ref['uid'], $ref['folder']);
        if ($header === null || !isset($header->parts) || !is_array($header->parts)) {
            return null;
        }

        foreach ($header->parts as $part) {
            if (is_object($part) && (string) ($part->mime_id ?? '') === $partId) {
                $content = $this->storage()->get_message_part(
                    $ref['uid'],
                    $partId,
                    $part,
                    null,
                    null,
                    false,
                    $maxBytes,
                    false
                );

                return is_string($content)
                    ? [
                        'content' => mb_substr($content, 0, $maxBytes),
                        'mime_type' => strtolower((string) ($part->mimetype ?? '')),
                    ]
                    : null;
            }
        }

        return null;
    }

    /**
     * @return array{folder: string, uid: int}|null
     */
    private function parseRef(string $messageId): ?array
    {
        $parts = explode(':', $messageId);
        if (count($parts) !== 3 || $parts[2] === '' || ctype_digit($parts[2]) === false) {
            return null;
        }

        $folder = base64_decode(strtr($parts[0], '-_', '+/'), true);

        return is_string($folder) && $folder !== '' ? ['folder' => $folder, 'uid' => (int) $parts[2]] : null;
    }

    private function storage(): \rcube_imap
    {
        return \rcmail::get_instance()->get_storage();
    }
}
