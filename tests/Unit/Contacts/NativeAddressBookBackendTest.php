<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Contacts;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Contacts\NativeAddressBookBackend;

final class NativeAddressBookBackendTest extends TestCase
{
    protected function setUp(): void
    {
        $rcmail = \rcmail::get_instance();
        $rcmail->sources = [
            '0' => ['id' => '0', 'name' => 'Personal', 'readonly' => false],
            '1' => ['id' => '1', 'name' => 'Collected recipients', 'readonly' => true],
            '2' => ['id' => '2', 'name' => 'Trusted senders', 'readonly' => true],
            'team' => ['id' => 'team', 'name' => 'Team', 'readonly' => false],
            'secret' => ['id' => 'secret', 'name' => 'Hidden', 'hidden' => true],
        ];
        $rcmail->book = new class extends \rcube_addressbook {
            public int $page = 1;
            public int $size = 10;
            /** @var array<string, mixed>|null */
            public ?array $lastFields = null;

            public function set_page($page): void
            {
                $this->page = (int) $page;
            }

            public function set_pagesize($size): void
            {
                $this->size = (int) $size;
            }

            public function list_records(?string $search = null, ?string $field = null): \rcube_addressbook_results
            {
                $start = ($this->page - 1) * $this->size;
                $rows = [];
                for ($i = 1; $i <= 30; $i++) {
                    $rows[] = ['ID' => (string) $i, 'name' => 'Contact ' . $i, 'email:home' => "c{$i}@example.test"];
                }

                return new \rcube_addressbook_results(array_slice($rows, $start, $this->size));
            }

            public function search(mixed $field, string $value, int $mode = 1): \rcube_addressbook_results
            {
                $this->lastFields = is_array($field) ? $field : [$field];

                return new \rcube_addressbook_results([
                    [
                        'ID' => '1',
                        'name' => 'Alice Smith',
                        'email' => ['first@example.test', 'accounts@example.test'],
                    ],
                    ['ID' => '2', 'name' => 'Bob', 'email:home' => 'bob@example.test'],
                ]);
            }
        };
    }

    public function testSourcesExcludeBuiltInAndHiddenBooks(): void
    {
        $backend = new NativeAddressBookBackend();
        self::assertSame(['team'], array_column($backend->listBooks(), 'id'));
    }

    public function testNativePaginationAcrossPages(): void
    {
        $backend = new NativeAddressBookBackend();
        $first = $backend->listContacts('team', 25, 0);
        self::assertCount(25, $first);
        self::assertSame('1', $first[0]['id']);

        $second = $backend->listContacts('team', 25, 25);
        self::assertCount(5, $second);
        self::assertSame('26', $second[0]['id']);
    }

    public function testSearchUsesNameAndEmailFields(): void
    {
        $backend = new NativeAddressBookBackend();
        $found = $backend->searchContacts('accounts@example.test', 'team', 25, 0);
        self::assertCount(1, $found);
        self::assertSame(['name', 'email'], \rcmail::get_instance()->book->lastFields);
    }

    public function testCrossBookOffsetIsAppliedOnce(): void
    {
        $rcmail = \rcmail::get_instance();
        $rcmail->sources = [
            'bookA' => ['id' => 'bookA', 'readonly' => false],
            'bookB' => ['id' => 'bookB', 'readonly' => false],
        ];
        $backend = new NativeAddressBookBackend();
        self::assertCount(4, $backend->searchContacts('example.test', ['bookA', 'bookB'], 25, 0));
        self::assertCount(1, $backend->searchContacts('example.test', ['bookA', 'bookB'], 25, 3));
        self::assertSame([], $backend->searchContacts('example.test', ['bookA', 'bookB'], 25, 4));
    }
}
