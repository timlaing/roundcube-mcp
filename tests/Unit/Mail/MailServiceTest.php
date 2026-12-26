<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Mail\FolderService;
use RoundcubeMcp\Mail\MailBackend;
use RoundcubeMcp\Mail\MailService;

final class MailServiceTest extends TestCase
{
    public function testHiddenFoldersNeverLeakAndSearchOnlyPermittedFolders(): void
    {
        $backend = new class implements MailBackend {
            public array $searched = [];

            public function listFolders(): array
            {
                return [
                    ['id' => 'INBOX', 'name' => 'INBOX', 'role' => 'inbox'],
                    ['id' => 'Medical', 'name' => 'Medical', 'role' => ''],
                    ['id' => 'Work', 'name' => 'Work', 'role' => ''],
                ];
            }

            public function getFolderStatus(string $folderId): ?array
            {
                return ['messages' => 3, 'unread' => 1];
            }

            public function listMessages(string $folderId, int $limit, int $offset, ?bool $unread = null): array
            {
                return [['id' => self::id($folderId, 1)]];
            }

            public function searchMessages(array $folders, array $criteria, int $limit, int $offset): array
            {
                $this->searched = $folders;

                return [['id' => self::id($folders[0], 2)]];
            }

            public function getMessage(string $messageId): ?array
            {
                return ['id' => $messageId, 'text' => 'synthetic body'];
            }

            public function getThread(string $messageId, int $limit): array
            {
                return [['id' => $messageId], ['id' => self::id('Medical', 1)]];
            }

            public function listIdentities(): array
            {
                return [['id' => '1', 'email' => 'alice@example.test']];
            }

            private static function id(string $folder, int $uid): string
            {
                return base64_encode($folder) . ':1:' . $uid;
            }
        };

        $policy = new GrantPolicy();
        $service = new MailService($backend, $policy);
        $allowed = ['INBOX', 'Medical', 'Work'];
        $hidden = ['Medical'];

        self::assertSame([], $service->listMessages('Medical', $allowed, $hidden));
        self::assertNull((new FolderService($backend, $policy))->getFolderStatus('Medical', $allowed, $hidden));
        self::assertNull($service->getMessage(base64_encode('Medical') . ':1:1', $allowed, $hidden));
        self::assertCount(1, $service->getThread(base64_encode('INBOX') . ':1:1', $allowed, $hidden));
        $service->searchMessages(['INBOX', 'Medical', 'Work'], ['subject' => 'synthetic'], $allowed, $hidden);
        self::assertSame(['INBOX', 'Work'], $backend->searched);
        self::assertArrayHasKey('text', $service->getMessage(base64_encode('INBOX') . ':1:1', $allowed, $hidden) ?? []);
    }
}
