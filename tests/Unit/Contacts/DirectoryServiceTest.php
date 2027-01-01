<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Contacts;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Contacts\AddressBookBackend;
use RoundcubeMcp\Contacts\DirectoryService;

final class DirectoryServiceTest extends TestCase
{
    public function testScopeAdminSwitchAndHiddenBooks(): void
    {
        $backend = $this->backend();
        $policy = new GrantPolicy();
        $service = new DirectoryService($backend, $policy, Config::fromArray([]));
        $read = ['contacts.directory.read'];

        self::assertSame([], $service->listBooks(['contacts.read'], []));
        self::assertFalse($service->bookAllowed('unknown', []));
        self::assertSame(['book1', 'hidden'], array_column($service->listBooks($read, []), 'id'));
        self::assertSame(['book1'], array_column($service->listBooks($read, ['hidden']), 'id'));
        self::assertSame(['hidden'], array_column($service->listBooks($read, ['book1']), 'id'));

        $backend->searchCalls = [];
        self::assertCount(1, $service->searchBooks('Synthetic', null, $read, ['hidden']));
        self::assertSame(['book1'], $backend->searchCalls);
        self::assertSame([], $service->searchBooks('Synthetic', 'hidden', $read, ['hidden']));
        self::assertSame([], $service->listBookContacts('hidden', $read, ['hidden']));
        self::assertCount(1, $service->listBookContacts('book1', $read, []));

        $disabled = new DirectoryService(
            $backend,
            $policy,
            Config::fromArray(['roundcube_mcp_allow_contacts_directory' => false])
        );
        self::assertSame([], $disabled->listBooks($read, []));

        $noContacts = new DirectoryService($backend, $policy, Config::fromArray(['roundcube_mcp_allow_contacts' => false]));
        self::assertSame([], $noContacts->listBooks($read, []));

        $adminHidden = new DirectoryService(
            $backend,
            $policy,
            Config::fromArray(['roundcube_mcp_hidden_address_books' => ['book1']])
        );
        self::assertSame(['hidden'], array_column($adminHidden->listBooks($read, []), 'id'));
        self::assertSame('hidden', $adminHidden->searchBooks('Synthetic', null, $read, [])[0]['book_id']);
    }

    /**
     * @return AddressBookBackend&object{searchCalls: list<string>}
     */
    private function backend(): AddressBookBackend
    {
        return new class implements AddressBookBackend {
            /** @var list<string> */
            public array $searchCalls = [];

            public function listBooks(): array
            {
                return [
                    ['id' => 'book1', 'name' => 'Team', 'readonly' => false],
                    ['id' => 'hidden', 'name' => 'Hidden', 'readonly' => false],
                ];
            }

            public function listContacts(string $bookId, int $limit, int $offset): array
            {
                return [['id' => '9', 'name' => 'Synthetic', 'book_id' => $bookId]];
            }

            /**
             * @param string|array<int, string>|null $bookId
             * @return list<array<string, mixed>>
             */
            public function searchContacts(string $query, string|array|null $bookId, int $limit, int $offset): array
            {
                $this->searchCalls = is_array($bookId) ? $bookId : (is_string($bookId) ? [$bookId] : []);
                if ($bookId === 'hidden' || (is_array($bookId) && in_array('hidden', $bookId, true))) {
                    return [['id' => 'h1', 'name' => $query, 'book_id' => 'hidden']];
                }

                return [['id' => '9', 'name' => $query, 'book_id' => 'book1']];
            }
        };
    }
}
