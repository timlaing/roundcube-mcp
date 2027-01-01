<?php

declare(strict_types=1);

namespace RoundcubeMcp\Contacts;

use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;

/**
 * Read-only policy boundary for additional native address books (issue #79).
 *
 * Requires explicit contacts.directory.read consent plus admin enablement and
 * enforces hidden-book exclusions before any backend access. Existing
 * contacts.read grants never gain access to additional address books.
 */
final class DirectoryService
{
    public function __construct(
        private readonly AddressBookBackend $backend,
        private readonly GrantPolicy $policy,
        private readonly Config $config,
    ) {
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function listBooks(array $scopes, array $hidden): array
    {
        if (!$this->readAllowed($scopes)) {
            return [];
        }

        $out = [];
        foreach ($this->backend->listBooks() as $book) {
            $id = (string) ($book['id'] ?? '');
            if ($this->bookAllowed($id, $hidden)) {
                $out[] = $book;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function listBookContacts(
        string $bookId,
        array $scopes,
        array $hidden,
        int $limit = 25,
        int $offset = 0
    ): array {
        if (!$this->readAllowed($scopes) || !$this->bookAllowed($bookId, $hidden)) {
            return [];
        }

        return $this->backend->listContacts($bookId, $this->boundLimit($limit), max(0, $offset));
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    /**
     * @param string|array<int, string>|null $bookId
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function searchBooks(
        string $query,
        string|array|null $bookId,
        array $scopes,
        array $hidden,
        int $limit = 25,
        int $offset = 0
    ): array {
        $clean = trim($query);
        if (
            !$this->readAllowed($scopes)
            || $clean === ''
        ) {
            return [];
        }

        $permitted = [];
        if (is_string($bookId)) {
            if (!$this->bookAllowed($bookId, $hidden)) {
                return [];
            }
            $permitted[] = $bookId;
        } elseif (is_array($bookId)) {
            foreach ($bookId as $id) {
                if ($this->bookAllowed($id, $hidden)) {
                    $permitted[] = $id;
                }
            }
            if ($permitted === []) {
                return [];
            }
        } else {
            foreach ($this->backend->listBooks() as $book) {
                $id = (string) ($book['id'] ?? '');
                if ($this->bookAllowed($id, $hidden)) {
                    $permitted[] = $id;
                }
            }
        }
        if ($permitted === []) {
            return [];
        }

        return $this->backend->searchContacts(
            mb_substr($clean, 0, 200),
            count($permitted) === 1 ? $permitted[0] : $permitted,
            $this->boundLimit($limit),
            max(0, $offset)
        );
    }

    /**
     * @param list<string> $hidden
     */
    public function bookAllowed(string $bookId, array $hidden): bool
    {
        return $bookId !== ''
            && strlen($bookId) <= 255
            && preg_match('/[\x00-\x1F\x7F]/', $bookId) !== 1
            && !in_array($bookId, $hidden, true)
            && !in_array($bookId, $this->config->hiddenAddressBooks(), true);
    }

    /**
     * @param list<string> $scopes
     */
    private function readAllowed(array $scopes): bool
    {
        return $this->config->allowContacts()
            && $this->config->allowContactsDirectory()
            && $this->policy->scopesGranted($scopes, ['contacts.directory.read']);
    }

    private function boundLimit(int $limit): int
    {
        return max(1, min(100, $limit));
    }
}
