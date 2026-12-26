<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Contacts;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Contacts\ContactBackend;
use RoundcubeMcp\Contacts\ContactService;

final class ContactServiceTest extends TestCase
{
    public function testScopesAndFieldValidation(): void
    {
        $backend = new class implements ContactBackend {
            public array $saved = [];

            public function listContacts(int $limit, int $offset): array
            {
                return [['id' => '1', 'name' => 'Synthetic']];
            }

            public function searchContacts(string $query, int $limit, int $offset): array
            {
                return [['id' => '1', 'name' => $query]];
            }

            public function getContact(string $contactId): ?array
            {
                return ['id' => $contactId];
            }

            public function saveContact(?string $contactId, array $data): ?array
            {
                $this->saved = $data;

                return ['id' => $contactId ?? 'new'] + $data;
            }

            public function deleteContact(string $contactId): bool
            {
                return $contactId === '1';
            }
        };

        $service = new ContactService($backend, new GrantPolicy());

        self::assertSame([], $service->listContacts(['mail.read']));
        self::assertNull($service->getContact('1', ['mail.read']));
        self::assertFalse($service->deleteContact('1', ['contacts.read']));
        self::assertNull($service->saveContact(null, ['name' => 'A', 'email' => 'bad'], ['contacts.write']));
        self::assertNotNull($service->saveContact(
            null,
            ['name' => 'Synthetic', 'email' => 'alice@example.test', 'phone' => '000'],
            ['contacts.write']
        ));
        self::assertSame('alice@example.test', $backend->saved['email']);
        self::assertTrue($service->deleteContact('1', ['contacts.write']));
    }
}
