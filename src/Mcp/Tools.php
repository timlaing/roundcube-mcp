<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use InvalidArgumentException;

/**
 * MCP tool registry and dispatch (roadmap R04 transport, R07/R11 definitions).
 */
final class Tools
{
    /**
     * Harmless connectivity check used to validate transport and auth.
     *
     * @return array<string, mixed>
     */
    public static function ping(): array
    {
        return ['status' => 'ok', 'server' => 'roundcube-mcp'];
    }

    /**
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function contactDefinitions(): array
    {
        $empty = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];

        return [
            [
                'name' => 'list_contacts',
                'description' => 'List personal address book entries.',
                'scope' => 'contacts.read',
                'inputSchema' => $empty,
            ],
            [
                'name' => 'search_contacts',
                'description' => 'Search personal address book entries.',
                'scope' => 'contacts.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['query'],
                    'properties' => ['query' => ['type' => 'string', 'maxLength' => 200]],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_contact',
                'description' => 'Read a single personal contact.',
                'scope' => 'contacts.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['contact_id'],
                    'properties' => ['contact_id' => ['type' => 'string', 'maxLength' => 255]],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'save_contact',
                'description' => 'Create or update a personal contact.',
                'scope' => 'contacts.write',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'contact_id' => ['type' => 'string', 'maxLength' => 255],
                        'name' => ['type' => 'string', 'maxLength' => 200],
                        'email' => ['type' => 'string', 'maxLength' => 254],
                        'phone' => ['type' => 'string', 'maxLength' => 50],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'delete_contact',
                'description' => 'Delete one personal contact. Irreversible; client confirmation is recommended.',
                'scope' => 'contacts.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['contact_id'],
                    'properties' => ['contact_id' => ['type' => 'string', 'maxLength' => 255]],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }
}
