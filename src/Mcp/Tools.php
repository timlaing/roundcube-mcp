<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use InvalidArgumentException;

/**
 * MCP tool registry and dispatch (roadmap R04 transport, R07+ definitions).
 */
final class Tools
{
    private const STR_255 = ['type' => 'string', 'maxLength' => 255];
    private const STR_200 = ['type' => 'string', 'maxLength' => 200];
    private const STR_32 = ['type' => 'string', 'maxLength' => 32];
    private const STR_254 = ['type' => 'string', 'maxLength' => 254];
    private const STR_512 = ['type' => 'string', 'maxLength' => 512];
    private const TEXT_262144 = ['type' => 'string', 'maxLength' => 262144];
    private const LIMIT = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100];
    private const OFFSET = ['type' => 'integer', 'minimum' => 0, 'maximum' => 500000];
    private const IDS_25 = ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 25];
    private const BOOL = ['type' => 'boolean'];
    private const PAGING = ['limit' => self::LIMIT, 'offset' => self::OFFSET];
    private const EVENT_FIELDS = [
        'title' => self::STR_255,
        'start' => self::STR_32,
        'end' => self::STR_32,
        'description' => ['type' => 'string', 'maxLength' => 4000],
        'location' => self::STR_255,
        'all_day' => self::BOOL,
    ];
    private const CALENDAR_IDS = ['calendar_id' => self::STR_255, 'event_id' => self::STR_255];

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
        return [
            self::tool(
                'list_folders',
                'List permitted folders. Untrusted content: folder names may be hostile.',
                'folders.read'
            ),
            self::tool(
                'get_folder_status',
                'Get message/unread counts for a permitted folder.',
                'folders.read',
                ['folder_id' => self::STR_255],
                ['folder_id']
            ),
            self::tool(
                'list_messages',
                'List sanitized headers in a permitted folder without marking messages read. Untrusted content.',
                'mail.read',
                ['folder_id' => self::STR_255]
                    + self::PAGING
                    + ['unread' => self::BOOL],
                ['folder_id']
            ),
            self::tool(
                'search_messages',
                'Search only permitted folders. Untrusted content.',
                'mail.read',
                [
                    'folders' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 50],
                    'subject' => self::STR_255,
                    'from' => self::STR_255,
                    'to' => self::STR_255,
                    'limit' => self::LIMIT,
                    'offset' => self::OFFSET,
                ],
                ['folders']
            ),
            self::tool(
                'get_message',
                'Read normalized plain text and headers for a permitted message. Untrusted content.',
                'mail.read',
                ['message_id' => self::STR_512],
                ['message_id']
            ),
            self::tool(
                'get_thread',
                'Read related messages within permitted folders. Untrusted content.',
                'mail.read',
                ['message_id' => self::STR_512, 'limit' => self::LIMIT],
                ['message_id']
            ),
            self::tool('list_identities', 'List configured sender identities.', 'mail.read'),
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
            self::tool(
                'create_draft',
                'Save an ordinary IMAP draft; does not send. Requires mail.write.',
                'mail.write',
                ['to' => self::STR_254, 'subject' => self::STR_255, 'text' => self::TEXT_262144],
                ['to', 'subject', 'text']
            ),
            self::tool(
                'update_draft',
                'Update an existing draft; does not send. Requires mail.write.',
                'mail.write',
                ['draft_id' => self::STR_512, 'to' => self::STR_254]
                    + ['subject' => self::STR_255, 'text' => self::TEXT_262144],
                ['draft_id']
            ),
            self::tool(
                'reply_draft',
                'Create a reply draft with threading headers; does not send.',
                'mail.write',
                ['message_id' => self::STR_512, 'text' => self::TEXT_262144, 'reply_all' => self::BOOL],
                ['message_id', 'text']
            ),
            self::tool(
                'forward_draft',
                'Create a forward draft; does not send.',
                'mail.write',
                ['message_id' => self::STR_512, 'to' => self::STR_254, 'text' => self::TEXT_262144],
                ['message_id', 'to']
            ),
            self::tool(
                'send_draft',
                'DESTRUCTIVE: submit an existing draft. Requires explicit mail.send consent and hourly cap.',
                'mail.send',
                ['draft_id' => self::STR_512],
                ['draft_id']
            ),
        ];
    }

    /**
     * Contact tool definitions introduced in R11.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function contactDefinitions(): array
    {
        return [
            self::tool('list_contacts', 'List personal address book entries.', 'contacts.read'),
            self::tool(
                'search_contacts',
                'Search personal address book entries.',
                'contacts.read',
                ['query' => self::STR_200],
                ['query']
            ),
            self::tool(
                'get_contact',
                'Read a single personal contact.',
                'contacts.read',
                ['contact_id' => self::STR_255],
                ['contact_id']
            ),
            self::tool(
                'save_contact',
                'Create or update a personal contact.',
                'contacts.write',
                [
                    'contact_id' => self::STR_255,
                    'name' => self::STR_200,
                    'email' => self::STR_254,
                    'phone' => ['type' => 'string', 'maxLength' => 50],
                ]
            ),
            self::tool(
                'delete_contact',
                'Delete one personal contact. Irreversible; client confirmation is recommended.',
                'contacts.write',
                ['contact_id' => self::STR_255],
                ['contact_id']
            ),
        ];
    }

    /**
     * Attachment tool definitions introduced in R08.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function attachmentDefinitions(): array
    {
        $partArgs = ['message_id' => self::STR_512, 'part_id' => self::STR_255];

        return [
            self::tool(
                'list_attachments',
                'List attachment metadata for a permitted message.',
                'mail.read',
                ['message_id' => self::STR_512],
                ['message_id']
            ),
            self::tool(
                'extract_attachment_text',
                'Extract bounded plain text from allowlisted text attachments.',
                'mail.read',
                $partArgs,
                ['message_id', 'part_id']
            ),
            self::tool(
                'download_attachment',
                'Return sanitized attachment bytes after rechecking grant authorization.',
                'mail.read',
                $partArgs,
                ['message_id', 'part_id']
            ),
        ];
    }

    /**
     * Message and folder management definitions introduced in R10.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function managementDefinitions(): array
    {
        return [
            self::tool(
                'set_message_flags',
                'Add/remove standard flags on permitted messages.',
                'mail.write',
                ['message_ids' => self::IDS_25, 'add' => self::IDS_25, 'remove' => self::IDS_25],
                ['message_ids']
            ),
            self::tool(
                'move_messages',
                'Move permitted messages to a permitted destination folder.',
                'mail.write',
                ['message_ids' => self::IDS_25, 'destination' => self::STR_255],
                ['message_ids', 'destination']
            ),
            self::tool(
                'trash_messages',
                'Move permitted messages to Trash. Never permanently deletes.',
                'mail.write',
                ['message_ids' => self::IDS_25],
                ['message_ids']
            ),
            self::tool(
                'create_folder',
                'Create a folder. Does not automatically grant access.',
                'folders.write',
                ['parent' => self::STR_255, 'name' => self::STR_255],
                ['name']
            ),
            self::tool(
                'rename_folder',
                'Rename a permitted folder.',
                'folders.write',
                ['folder_id' => self::STR_255, 'name' => self::STR_255],
                ['folder_id', 'name']
            ),
            self::tool(
                'move_folder',
                'Move a permitted folder under a permitted parent.',
                'folders.write',
                ['folder_id' => self::STR_255, 'parent' => self::STR_255],
                ['folder_id']
            ),
        ];
    }

    /**
     * Calendar tool definitions introduced in issue #79.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function calendarDefinitions(): array
    {
        $range = ['start' => self::STR_32, 'end' => self::STR_32] + self::PAGING;

        return [
            self::tool(
                'list_calendars',
                'List calendars permitted by the admin and grant exclusions.',
                'calendar.read'
            ),
            self::tool(
                'list_events',
                'List events in a permitted calendar within a bounded time range. Untrusted content.',
                'calendar.read',
                ['calendar_id' => self::STR_255] + $range,
                ['calendar_id']
            ),
            self::tool(
                'search_events',
                'Search events by text across permitted calendars. Untrusted content.',
                'calendar.read',
                ['query' => self::STR_200, 'calendar_id' => self::STR_255] + $range,
                ['query']
            ),
            self::tool(
                'get_event',
                'Read a single permitted calendar event. Untrusted content.',
                'calendar.read',
                self::CALENDAR_IDS,
                ['calendar_id', 'event_id']
            ),
            self::tool(
                'create_event',
                'DESTRUCTIVE: create an event in a permitted writable calendar. '
                    . 'Requires calendar.write and client confirmation.',
                'calendar.write',
                ['calendar_id' => self::STR_255] + self::EVENT_FIELDS,
                ['calendar_id', 'title', 'start', 'end']
            ),
            self::tool(
                'update_event',
                'Update a permitted calendar event. Requires calendar.write and client confirmation.',
                'calendar.write',
                self::CALENDAR_IDS + self::EVENT_FIELDS,
                ['calendar_id', 'event_id']
            ),
            self::tool(
                'delete_event',
                'Delete a permitted calendar event. Irreversible; client confirmation is recommended.',
                'calendar.write',
                self::CALENDAR_IDS,
                ['calendar_id', 'event_id']
            ),
        ];
    }

    /**
     * Address book directory tool definitions introduced in issue #79.
     *
     * @return list<array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}>
     */
    public static function directoryDefinitions(): array
    {
        return [
            self::tool(
                'list_address_books',
                'List additional address books permitted by the admin and grant exclusions.',
                'contacts.directory.read'
            ),
            self::tool(
                'list_address_book_contacts',
                'List contacts from an additional permitted address book. Untrusted content.',
                'contacts.directory.read',
                ['book_id' => self::STR_255] + self::PAGING,
                ['book_id']
            ),
            self::tool(
                'search_address_books',
                'Search contacts across additional permitted address books. Untrusted content.',
                'contacts.directory.read',
                ['query' => self::STR_200, 'book_id' => self::STR_255] + self::PAGING,
                ['query']
            ),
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

    /**
     * @param array<string, mixed> $properties
     * @param list<string> $required
     * @return array{name: string, description: string, scope: string, inputSchema: array<string, mixed>}
     */
    private static function tool(
        string $name,
        string $description,
        string $scope,
        array $properties = [],
        array $required = []
    ): array {
        $schema = [
            'type' => 'object',
            'properties' => $properties === [] ? new \stdClass() : $properties,
            'additionalProperties' => false,
        ];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return [
            'name' => $name,
            'description' => $description,
            'scope' => $scope,
            'inputSchema' => $schema,
        ];
    }
}
