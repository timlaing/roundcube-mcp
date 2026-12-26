<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Mail\MutationBackend;
use RoundcubeMcp\Mail\MutationService;

final class MutationServiceTest extends TestCase
{
    public function testHiddenFoldersAndUnscopedOperationsDenied(): void
    {
        $backend = new class implements MutationBackend {
            public array $moved = [];

            public function setFlags(array $messageIds, array $add, array $remove): array
            {
                return array_fill_keys($messageIds, true);
            }

            public function moveMessages(array $messageIds, string $destination): array
            {
                $this->moved = [$destination, $messageIds];

                return array_fill_keys($messageIds, true);
            }

            public function createFolder(string $parent, string $name): ?string
            {
                return $name;
            }

            public function renameFolder(string $folderId, string $newName): bool
            {
                return true;
            }

            public function moveFolder(string $folderId, string $newParent): bool
            {
                return true;
            }
        };

        $service = new MutationService($backend, new GrantPolicy());
        $allowed = ['INBOX', 'Medical', 'Trash'];
        $hidden = ['Medical'];
        $inboxId = base64_encode('INBOX') . ':1:1';
        $medicalId = base64_encode('Medical') . ':1:1';

        self::assertSame([], $service->moveMessages([$inboxId], 'Medical', ['mail.write'], $allowed, $hidden));
        self::assertFalse($service->renameFolder('Medical', 'Renamed', ['folders.write'], $allowed, $hidden));
        self::assertSame([], $service->setFlags([$medicalId], ['Flagged'], [], ['mail.write'], $allowed, $hidden));

        $service->trashMessages([$inboxId, $medicalId], 'Trash', ['mail.write'], $allowed, $hidden);
        self::assertSame(['Trash', [$inboxId]], $backend->moved);
    }
}
