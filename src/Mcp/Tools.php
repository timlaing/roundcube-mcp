<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use InvalidArgumentException;

/**
 * MCP tool registry and dispatch (roadmap R04 transport, R07+ definitions).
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
     * Read-only tool definitions introduced in R07.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function readDefinitions(): array
    {
        $emptyObject = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];

        return [
            [
                'name' => 'list_folders',
                'description' => 'List permitted folders. Untrusted content: folder names may be hostile.',
                'scope' => 'folders.read',
                'inputSchema' => $emptyObject,
            ],
            [
                'name' => 'get_folder_status',
                'description' => 'Get message/unread counts for a permitted folder.',
                'scope' => 'folders.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['folder_id'],
                    'properties' => ['folder_id' => ['type' => 'string', 'maxLength' => 255]],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_messages',
                'description' => 'List sanitized headers in a permitted folder without marking messages read. '
                    . 'Untrusted content.',
                'scope' => 'mail.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['folder_id'],
                    'properties' => [
                        'folder_id' => ['type' => 'string', 'maxLength' => 255],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                        'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 500000],
                        'unread' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'search_messages',
                'description' => 'Search only permitted folders. Untrusted content.',
                'scope' => 'mail.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['folders'],
                    'properties' => [
                        'folders' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 50],
                        'subject' => ['type' => 'string', 'maxLength' => 255],
                        'from' => ['type' => 'string', 'maxLength' => 255],
                        'to' => ['type' => 'string', 'maxLength' => 255],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                        'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 500000],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_message',
                'description' => 'Read normalized plain text and headers for a permitted message. Untrusted content.',
                'scope' => 'mail.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_id'],
                    'properties' => ['message_id' => ['type' => 'string', 'maxLength' => 512]],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_thread',
                'description' => 'Read related messages within permitted folders. Untrusted content.',
                'scope' => 'mail.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_id'],
                    'properties' => [
                        'message_id' => ['type' => 'string', 'maxLength' => 512],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_identities',
                'description' => 'List configured sender identities.',
                'scope' => 'mail.read',
                'inputSchema' => $emptyObject,
            ],
        ];
    }

    /**
     * Draft and controlled-send tool definitions introduced in R09.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function draftDefinitions(): array
    {
        return [
            [
                'name' => 'create_draft',
                'description' => 'Save an ordinary IMAP draft; does not send. Requires mail.write.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['to', 'subject', 'text'],
                    'properties' => [
                        'to' => ['type' => 'string', 'maxLength' => 254],
                        'subject' => ['type' => 'string', 'maxLength' => 255],
                        'text' => ['type' => 'string', 'maxLength' => 262144],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'update_draft',
                'description' => 'Update an existing draft; does not send. Requires mail.write.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['draft_id'],
                    'properties' => [
                        'draft_id' => ['type' => 'string', 'maxLength' => 512],
                        'to' => ['type' => 'string', 'maxLength' => 254],
                        'subject' => ['type' => 'string', 'maxLength' => 255],
                        'text' => ['type' => 'string', 'maxLength' => 262144],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'reply_draft',
                'description' => 'Create a reply draft with threading headers; does not send.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_id', 'text'],
                    'properties' => [
                        'message_id' => ['type' => 'string', 'maxLength' => 512],
                        'text' => ['type' => 'string', 'maxLength' => 262144],
                        'reply_all' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'forward_draft',
                'description' => 'Create a forward draft; does not send.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_id', 'to'],
                    'properties' => [
                        'message_id' => ['type' => 'string', 'maxLength' => 512],
                        'to' => ['type' => 'string', 'maxLength' => 254],
                        'text' => ['type' => 'string', 'maxLength' => 262144],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'send_draft',
                'description' => 'DESTRUCTIVE: submit an existing draft. Requires explicit mail.send consent '
                    . 'and hourly cap.',
                'scope' => 'mail.send',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['draft_id'],
                    'properties' => ['draft_id' => ['type' => 'string', 'maxLength' => 512]],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * Contact tool definitions introduced in R11.
     *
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

    /**
     * Attachment tool definitions introduced in R08.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function attachmentDefinitions(): array
    {
        $partArgs = [
            'type' => 'object',
            'required' => ['message_id', 'part_id'],
            'properties' => [
                'message_id' => ['type' => 'string', 'maxLength' => 512],
                'part_id' => ['type' => 'string', 'maxLength' => 255],
            ],
            'additionalProperties' => false,
        ];

        return [
            [
                'name' => 'list_attachments',
                'description' => 'List attachment metadata for a permitted message.',
                'scope' => 'mail.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_id'],
                    'properties' => ['message_id' => ['type' => 'string', 'maxLength' => 512]],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'extract_attachment_text',
                'description' => 'Extract bounded plain text from allowlisted text attachments.',
                'scope' => 'mail.read',
                'inputSchema' => $partArgs,
            ],
            [
                'name' => 'download_attachment',
                'description' => 'Return sanitized attachment bytes after rechecking grant authorization.',
                'scope' => 'mail.read',
                'inputSchema' => $partArgs,
            ],
        ];
    }

    /**
     * Message and folder management definitions introduced in R10.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function managementDefinitions(): array
    {
        $ids = ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 25];

        return [
            [
                'name' => 'set_message_flags',
                'description' => 'Add/remove standard flags on permitted messages.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_ids'],
                    'properties' => ['message_ids' => $ids, 'add' => $ids, 'remove' => $ids],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'move_messages',
                'description' => 'Move permitted messages to a permitted destination folder.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_ids', 'destination'],
                    'properties' => [
                        'message_ids' => $ids,
                        'destination' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'trash_messages',
                'description' => 'Move permitted messages to Trash. Never permanently deletes.',
                'scope' => 'mail.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['message_ids'],
                    'properties' => ['message_ids' => $ids],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'create_folder',
                'description' => 'Create a folder. Does not automatically grant access.',
                'scope' => 'folders.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['name'],
                    'properties' => [
                        'parent' => ['type' => 'string', 'maxLength' => 255],
                        'name' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'rename_folder',
                'description' => 'Rename a permitted folder.',
                'scope' => 'folders.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['folder_id', 'name'],
                    'properties' => [
                        'folder_id' => ['type' => 'string', 'maxLength' => 255],
                        'name' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'move_folder',
                'description' => 'Move a permitted folder under a permitted parent.',
                'scope' => 'folders.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['folder_id'],
                    'properties' => [
                        'folder_id' => ['type' => 'string', 'maxLength' => 255],
                        'parent' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * Calendar tool definitions introduced in issue #79.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function calendarDefinitions(): array
    {
        $empty = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
        $limit = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100];
        $offset = ['type' => 'integer', 'minimum' => 0, 'maximum' => 500000];

        return [
            [
                'name' => 'list_calendars',
                'description' => 'List calendars permitted by the admin and grant exclusions.',
                'scope' => 'calendar.read',
                'inputSchema' => $empty,
            ],
            [
                'name' => 'list_events',
                'description' => 'List events in a permitted calendar within a bounded time range. Untrusted content.',
                'scope' => 'calendar.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['calendar_id'],
                    'properties' => [
                        'calendar_id' => ['type' => 'string', 'maxLength' => 255],
                        'start' => ['type' => 'string', 'maxLength' => 32],
                        'end' => ['type' => 'string', 'maxLength' => 32],
                        'limit' => $limit,
                        'offset' => $offset,
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'search_events',
                'description' => 'Search events by text across permitted calendars. Untrusted content.',
                'scope' => 'calendar.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['query'],
                    'properties' => [
                        'query' => ['type' => 'string', 'maxLength' => 200],
                        'calendar_id' => ['type' => 'string', 'maxLength' => 255],
                        'start' => ['type' => 'string', 'maxLength' => 32],
                        'end' => ['type' => 'string', 'maxLength' => 32],
                        'limit' => $limit,
                        'offset' => $offset,
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_event',
                'description' => 'Read a single permitted calendar event. Untrusted content.',
                'scope' => 'calendar.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['calendar_id', 'event_id'],
                    'properties' => [
                        'calendar_id' => ['type' => 'string', 'maxLength' => 255],
                        'event_id' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'create_event',
                'description' => 'DESTRUCTIVE: create an event in a permitted writable calendar. '
                    . 'Requires calendar.write and client confirmation.',
                'scope' => 'calendar.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['calendar_id', 'title', 'start', 'end'],
                    'properties' => [
                        'calendar_id' => ['type' => 'string', 'maxLength' => 255],
                        'title' => ['type' => 'string', 'maxLength' => 255],
                        'start' => ['type' => 'string', 'maxLength' => 32],
                        'end' => ['type' => 'string', 'maxLength' => 32],
                        'description' => ['type' => 'string', 'maxLength' => 4000],
                        'location' => ['type' => 'string', 'maxLength' => 255],
                        'all_day' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'update_event',
                'description' => 'Update a permitted calendar event. Requires calendar.write and client confirmation.',
                'scope' => 'calendar.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['calendar_id', 'event_id'],
                    'properties' => [
                        'calendar_id' => ['type' => 'string', 'maxLength' => 255],
                        'event_id' => ['type' => 'string', 'maxLength' => 255],
                        'title' => ['type' => 'string', 'maxLength' => 255],
                        'start' => ['type' => 'string', 'maxLength' => 32],
                        'end' => ['type' => 'string', 'maxLength' => 32],
                        'description' => ['type' => 'string', 'maxLength' => 4000],
                        'location' => ['type' => 'string', 'maxLength' => 255],
                        'all_day' => ['type' => 'boolean'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'delete_event',
                'description' => 'Delete a permitted calendar event. Irreversible; client confirmation is recommended.',
                'scope' => 'calendar.write',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['calendar_id', 'event_id'],
                    'properties' => [
                        'calendar_id' => ['type' => 'string', 'maxLength' => 255],
                        'event_id' => ['type' => 'string', 'maxLength' => 255],
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * Address book directory tool definitions introduced in issue #79.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function directoryDefinitions(): array
    {
        $limit = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100];
        $offset = ['type' => 'integer', 'minimum' => 0, 'maximum' => 500000];
        $empty = ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];

        return [
            [
                'name' => 'list_address_books',
                'description' => 'List additional address books permitted by the admin and grant exclusions.',
                'scope' => 'contacts.directory.read',
                'inputSchema' => $empty,
            ],
            [
                'name' => 'list_address_book_contacts',
                'description' => 'List contacts from an additional permitted address book. Untrusted content.',
                'scope' => 'contacts.directory.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['book_id'],
                    'properties' => [
                        'book_id' => ['type' => 'string', 'maxLength' => 255],
                        'limit' => $limit,
                        'offset' => $offset,
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'search_address_books',
                'description' => 'Search contacts across additional permitted address books. Untrusted content.',
                'scope' => 'contacts.directory.read',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['query'],
                    'properties' => [
                        'query' => ['type' => 'string', 'maxLength' => 200],
                        'book_id' => ['type' => 'string', 'maxLength' => 255],
                        'limit' => $limit,
                        'offset' => $offset,
                    ],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * All 36 advertised tool definitions (R07-R11 plus issue #79).
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function allDefinitions(): array
    {
        return array_merge(
            self::readDefinitions(),
            self::attachmentDefinitions(),
            self::draftDefinitions(),
            self::managementDefinitions(),
            self::contactDefinitions(),
            self::calendarDefinitions(),
            self::directoryDefinitions()
        );
    }

    /**
     * Validate tool arguments against known definitions.
     *
     * @param array<string, mixed> $args
     * @throws InvalidArgumentException on unknown tool or missing required argument.
     */
    public static function validateCall(string $name, array $args): void
    {
        foreach (self::allDefinitions() as $definition) {
            if ($definition['name'] !== $name) {
                continue;
            }

            foreach ($definition['inputSchema']['required'] ?? [] as $required) {
                if (!isset($args[$required]) || $args[$required] === '') {
                    throw new InvalidArgumentException("Missing required argument: {$required}");
                }
            }

            return;
        }

        throw new InvalidArgumentException("Unknown tool: {$name}");
    }
}
