<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Mail\AttachmentBackend;
use RoundcubeMcp\Mail\AttachmentService;

final class AttachmentServiceTest extends TestCase
{
    public function testAttachmentsRequireEnablementAndHiddenFolderIsDenied(): void
    {
        $backend = new class implements AttachmentBackend {
            public function listAttachments(string $messageId): array
            {
                return [['part_id' => '2', 'filename' => '../evil.txt', 'mime_type' => 'text/plain', 'size' => 12]];
            }

            public function readPart(string $messageId, string $partId, int $maxBytes): ?array
            {
                return ['content' => "hello\n", 'mime_type' => 'text/plain'];
            }
        };

        $disabled = new AttachmentService($backend, new GrantPolicy(), Config::fromArray([]));
        $enabled = new AttachmentService(
            $backend,
            new GrantPolicy(),
            Config::fromArray(['roundcube_mcp_allow_attachments' => true])
        );
        $inbox = base64_encode('INBOX') . ':1:1';
        $hidden = base64_encode('Private') . ':1:1';

        self::assertSame([], $disabled->listAttachments($inbox, ['mail.read'], ['INBOX'], []));
        self::assertSame(
            [['part_id' => '2', 'filename' => 'evil.txt', 'mime_type' => 'text/plain', 'size' => 12]],
            $enabled->listAttachments($inbox, ['mail.read'], ['INBOX'], [])
        );
        self::assertSame([], $enabled->listAttachments($hidden, ['mail.read'], ['INBOX', 'Private'], ['Private']));
        self::assertNull($enabled->extractText($hidden, '2', ['mail.read'], ['INBOX', 'Private'], ['Private']));
        self::assertSame(
            "hello\n",
            $enabled->extractText($inbox, '2', ['mail.read'], ['INBOX'], [])['text']
        );
    }
}
