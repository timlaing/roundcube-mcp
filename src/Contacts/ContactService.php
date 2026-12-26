<?php

declare(strict_types=1);

namespace RoundcubeMcp\Contacts;

use RoundcubeMcp\Auth\GrantPolicy;

/**
 * Personal address book operations through native Roundcube APIs (R11).
 *
 * Enforces scope before every operation and validates fields/bounds. No bulk
 * delete or shared/global address book access.
 */
final class ContactService
{
    public function __construct(
        private readonly ContactBackend $backend,
        private readonly GrantPolicy $policy,
    ) {
    }

    /**
     * @param list<string> $scopes
     * @return list<array<string, mixed>>
     */
    public function listContacts(array $scopes, int $limit = 25, int $offset = 0): array
    {
        if (!$this->policy->scopesGranted($scopes, ['contacts.read'])) {
            return [];
        }

        return $this->backend->listContacts($this->boundLimit($limit), max(0, $offset));
    }

    /**
     * @param list<string> $scopes
     * @return list<array<string, mixed>>
     */
    public function searchContacts(string $query, array $scopes, int $limit = 25, int $offset = 0): array
    {
        if (!$this->policy->scopesGranted($scopes, ['contacts.read']) || trim($query) === '') {
            return [];
        }

        return $this->backend->searchContacts(
            mb_substr(trim($query), 0, 200),
            $this->boundLimit($limit),
            max(0, $offset)
        );
    }

    /**
     * @param list<string> $scopes
     * @return array<string, mixed>|null
     */
    public function getContact(string $contactId, array $scopes): ?array
    {
        if (!$this->policy->scopesGranted($scopes, ['contacts.read']) || $contactId === '') {
            return null;
        }

        return $this->backend->getContact($contactId);
    }

    /**
     * @param list<string> $scopes
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function saveContact(?string $contactId, array $data, array $scopes): ?array
    {
        if (!$this->policy->scopesGranted($scopes, ['contacts.write'])) {
            return null;
        }

        $name = isset($data['name']) && is_string($data['name']) ? trim($data['name']) : '';
        $email = isset($data['email']) && is_string($data['email']) ? trim($data['email']) : '';

        if ($name === '' && $email === '') {
            return null;
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $clean = [
            'name' => mb_substr($name, 0, 200),
            'email' => mb_substr($email, 0, 254),
        ];

        if (isset($data['phone']) && is_string($data['phone'])) {
            $clean['phone'] = mb_substr(trim($data['phone']), 0, 50);
        }

        return $this->backend->saveContact($contactId, $clean);
    }

    /**
     * @param list<string> $scopes
     */
    public function deleteContact(string $contactId, array $scopes): bool
    {
        if ($contactId === '' || !$this->policy->scopesGranted($scopes, ['contacts.write'])) {
            return false;
        }

        return $this->backend->deleteContact($contactId);
    }

    private function boundLimit(int $limit): int
    {
        return max(1, min(100, $limit));
    }
}
