<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Mail\DraftBackend;
use RoundcubeMcp\Mail\DraftService;

final class DraftServiceTest extends TestCase
{
    public function testSendRequiresExplicitConsentAndCap(): void
    {
        $backend = new class implements DraftBackend {
            public function saveDraft(array $draft): ?array
            {
                return ['id' => 'draft-1'];
            }

            public function getDraft(string $draftId): ?array
            {
                return ['id' => $draftId, 'to' => 'bob@example.test'];
            }

            public function updateDraft(string $draftId, array $draft): ?array
            {
                return ['id' => $draftId];
            }

            public function sendDraft(string $draftId): bool
            {
                return true;
            }
        };

        $config = Config::fromArray([
            'roundcube_mcp_read_only' => false,
            'roundcube_mcp_allow_send' => true,
        ]);
        $service = new DraftService($backend, new GrantPolicy(), $config);

        self::assertNull($service->createDraft(['to' => "bob@example.test\r\nBcc: evil@x.test", 'subject' => 'x', 'text' => 'y'], ['mail.write']));
        self::assertNotNull($service->createDraft(['to' => 'bob@example.test', 'subject' => 'x', 'text' => 'y'], ['mail.write']));
        self::assertFalse($service->sendDraft('draft-1', ['mail.write'], static fn (): bool => true));
        self::assertTrue($service->sendDraft('draft-1', ['mail.write', 'mail.send'], static fn (): bool => true));
        self::assertFalse($service->sendDraft('draft-1', ['mail.write', 'mail.send'], static fn (): bool => false));
    }
}
