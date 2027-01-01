<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mcp;

use InvalidArgumentException;
use RoundcubeMcp\Audit\Activity;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Calendar\CalendarService;
use RoundcubeMcp\Contacts\ContactService;
use RoundcubeMcp\Contacts\DirectoryService;
use RoundcubeMcp\Mail\AttachmentService;
use RoundcubeMcp\Mail\DraftService;
use RoundcubeMcp\Mail\FolderService;
use RoundcubeMcp\Mail\MailService;
use RoundcubeMcp\Mail\MutationService;

/**
 * Dispatches MCP tool calls through the central policy and service layers.
 *
 * Every call passes the grant's scopes and folder selection; services enforced
 * folder isolation before any backend access.
 */
final class ToolExecutor
{
    public function __construct(
        private readonly GrantPolicy $policy,
        private readonly FolderService $folders,
        private readonly MailService $mail,
        private readonly AttachmentService $attachments,
        private readonly DraftService $drafts,
        private readonly MutationService $mutations,
        private readonly ContactService $contacts,
        private readonly CalendarService $calendar,
        private readonly DirectoryService $directory,
        private readonly Repository $repository,
        private readonly Activity $activity,
    ) {
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    public function execute(string $name, array $args, ToolContext $ctx): array
    {
        Tools::validateCall($name, $args);

        $scopes = $ctx->scopes;
        $allowed = $ctx->allowedFolders;
        $hidden = $ctx->hiddenFolders;
        $hiddenCalendars = $ctx->hiddenCalendars;
        $hiddenAddressBooks = $ctx->hiddenAddressBooks;

        return match ($name) {
            'list_folders' => ['folders' => $this->folders->listFolders($allowed, $hidden)],
            'get_folder_status' => $this->folderStatus((string) $args['folder_id'], $allowed, $hidden),
            'list_messages' => [
                'messages' => $this->mail->listMessages(
                    (string) $args['folder_id'],
                    $allowed,
                    $hidden,
                    isset($args['limit']) ? (int) $args['limit'] : 25,
                    isset($args['offset']) ? (int) $args['offset'] : 0,
                    isset($args['unread']) ? (bool) $args['unread'] : null
                ),
            ],
            'search_messages' => [
                'messages' => $this->mail->searchMessages(
                    $this->stringList($args['folders'] ?? []),
                    $args,
                    $allowed,
                    $hidden,
                    isset($args['limit']) ? (int) $args['limit'] : 25,
                    isset($args['offset']) ? (int) $args['offset'] : 0
                ),
            ],
            'get_message' => $this->message((string) $args['message_id'], $allowed, $hidden),
            'get_thread' => [
                'messages' => $this->mail->getThread((string) $args['message_id'], $allowed, $hidden),
            ],
            'list_identities' => ['identities' => $this->mail->listIdentities()],

            'list_attachments' => [
                'attachments' => $this->attachments->listAttachments(
                    (string) $args['message_id'],
                    $scopes,
                    $allowed,
                    $hidden
                ),
            ],
            'extract_attachment_text' => $this->attachmentText($args, $scopes, $allowed, $hidden),
            'download_attachment' => $this->attachmentDownload($args, $scopes, $allowed, $hidden),

            'create_draft' => $this->draft($this->drafts->createDraft($args, $scopes)),
            'update_draft' => $this->draft($this->drafts->updateDraft((string) $args['draft_id'], $args, $scopes)),
            'reply_draft' => $this->draft($this->drafts->replyDraft(
                (string) $args['message_id'],
                isset($args['text']) && is_string($args['text']) ? $args['text'] : '',
                $scopes,
                isset($args['reply_all']) ? (bool) $args['reply_all'] : false
            )),
            'forward_draft' => $this->draft($this->drafts->forwardDraft(
                (string) $args['message_id'],
                (string) $args['to'],
                isset($args['text']) && is_string($args['text']) ? $args['text'] : '',
                $scopes
            )),
            'send_draft' => (function () use ($ctx, $scopes, $args): array {
                $sent = $this->drafts->sendDraft(
                    (string) $args['draft_id'],
                    $scopes,
                    fn (int $limit): bool => $this->sendAllowed($ctx->userId, $limit, $scopes)
                );
                if ($sent) {
                    $this->activity->record($ctx->userId, 'mail.send', 'ok');
                }
                return ['sent' => $sent];
            })(),

            'set_message_flags' => ['results' => $this->mutations->setFlags(
                $this->stringList($args['message_ids'] ?? []),
                $this->stringList($args['add'] ?? []),
                $this->stringList($args['remove'] ?? []),
                $scopes,
                $allowed,
                $hidden
            )],
            'move_messages' => ['results' => $this->mutations->moveMessages(
                $this->stringList($args['message_ids'] ?? []),
                (string) $args['destination'],
                $scopes,
                $allowed,
                $hidden
            )],
            'trash_messages' => ['results' => $this->mutations->trashMessages(
                $this->stringList($args['message_ids'] ?? []),
                'Trash',
                $scopes,
                $allowed,
                $hidden
            )],
            'create_folder' => ['folder' => $this->mutations->createFolder(
                isset($args['parent']) ? (string) $args['parent'] : '',
                (string) $args['name'],
                $scopes,
                $allowed,
                $hidden
            )],
            'rename_folder' => ['renamed' => $this->mutations->renameFolder(
                (string) $args['folder_id'],
                (string) $args['name'],
                $scopes,
                $allowed,
                $hidden
            )],
            'move_folder' => ['moved' => $this->mutations->moveFolder(
                (string) $args['folder_id'],
                isset($args['parent']) ? (string) $args['parent'] : '',
                $scopes,
                $allowed,
                $hidden
            )],

            'list_contacts' => ['contacts' => $this->contacts->listContacts($scopes)],
            'search_contacts' => ['contacts' => $this->contacts->searchContacts((string) $args['query'], $scopes)],
            'get_contact' => $this->contact($this->contacts->getContact((string) $args['contact_id'], $scopes)),
            'save_contact' => $this->contact($this->contacts->saveContact(
                isset($args['contact_id']) ? (string) $args['contact_id'] : null,
                $args,
                $scopes
            )),
            'delete_contact' => ['deleted' => $this->contacts->deleteContact((string) $args['contact_id'], $scopes)],

            default => $this->dispatchExtended($name, $args, $ctx),
        };
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array<string, mixed>
     */
    private function folderStatus(string $folderId, array $allowed, array $hidden): array
    {
        $status = $this->folders->getFolderStatus($folderId, $allowed, $hidden);

        return $status === null ? ['error' => 'folder_not_permitted'] : $status;
    }

    /**
     * @param list<string> $allowed
     * @param list<string> $hidden
     * @return array<string, mixed>
     */
    private function message(string $messageId, array $allowed, array $hidden): array
    {
        $message = $this->mail->getMessage($messageId, $allowed, $hidden);

        return $message === null ? ['error' => 'message_not_permitted'] : $message;
    }

    /**
     * @param array<string, mixed> $args
     * @param list<string>         $scopes
     * @param list<string>         $allowed
     * @param list<string>         $hidden
     * @return array<string, mixed>
     */
    private function attachmentText(array $args, array $scopes, array $allowed, array $hidden): array
    {
        $text = $this->attachments->extractText(
            (string) $args['message_id'],
            (string) $args['part_id'],
            $scopes,
            $allowed,
            $hidden
        );

        return $text ?? ['error' => 'attachment_not_permitted'];
    }

    /**
     * @param array<string, mixed> $args
     * @param list<string>         $scopes
     * @param list<string>         $allowed
     * @param list<string>         $hidden
     * @return array<string, mixed>
     */
    private function attachmentDownload(array $args, array $scopes, array $allowed, array $hidden): array
    {
        $part = $this->attachments->download(
            (string) $args['message_id'],
            (string) $args['part_id'],
            $scopes,
            $allowed,
            $hidden
        );

        return $part ?? ['error' => 'attachment_not_permitted'];
    }

    /**
     * @param array{id: string}|null $result
     * @return array<string, mixed>
     */
    private function draft(?array $result): array
    {
        return $result ?? ['error' => 'draft_not_permitted'];
    }

    /**
     * @param array<string, mixed>|null $contact
     * @return array<string, mixed>
     */
    private function contact(?array $contact): array
    {
        return $contact ?? ['error' => 'contact_not_permitted'];
    }

    /**
     * @param array<string, mixed>|null $event
     * @return array<string, mixed>
     */
    private function calendarEvent(?array $event): array
    {
        return $event ?? ['error' => 'event_not_permitted'];
    }

    /**
     * @param list<string> $scopes
     */
    private function sendAllowed(string $userId, int $limit, array $scopes): bool
    {
        if ($userId === '' || $limit < 1 || !$this->policy->scopesGranted($scopes, ['mail.send'])) {
            return false;
        }

        $sent = $this->repository->countRecentActions($userId, 'mail.send', 'ok', time() - 3600);
        if ($sent >= $limit) {
            $this->activity->record($userId, 'mail.send', 'denied');

            return false;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function dispatchExtended(string $name, array $args, ToolContext $ctx): array
    {
        $calendarTools = [
            'list_calendars', 'list_events', 'search_events', 'get_event',
            'create_event', 'update_event', 'delete_event',
        ];
        if (in_array($name, $calendarTools, true)) {
            return $this->dispatchCalendar($name, $args, $ctx);
        }
        if (in_array($name, ['list_address_books', 'list_address_book_contacts', 'search_address_books'], true)) {
            return $this->dispatchDirectory($name, $args, $ctx);
        }

        throw new InvalidArgumentException("Unknown tool: {$name}");
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function dispatchCalendar(string $name, array $args, ToolContext $ctx): array
    {
        $scopes = $ctx->scopes;
        $hidden = $ctx->hiddenCalendars;
        $result = match ($name) {
            'list_calendars' => ['calendars' => $this->calendar->listCalendars($scopes, $hidden)],
            'list_events' => ['events' => $this->calendar->listEvents(
                (string) $args['calendar_id'],
                $scopes,
                $hidden,
                isset($args['limit']) ? (int) $args['limit'] : 25,
                isset($args['offset']) ? (int) $args['offset'] : 0,
                $this->stringOrNull($args['start'] ?? null),
                $this->stringOrNull($args['end'] ?? null)
            )],
            'search_events' => ['events' => $this->calendar->searchEvents(
                (string) $args['query'],
                $this->stringOrNull($args['calendar_id'] ?? null),
                $scopes,
                $hidden,
                isset($args['limit']) ? (int) $args['limit'] : 25,
                isset($args['offset']) ? (int) $args['offset'] : 0,
                [
                    'start' => $this->stringOrNull($args['start'] ?? null),
                    'end' => $this->stringOrNull($args['end'] ?? null),
                ]
            )],
            'get_event' => $this->calendarEvent($this->calendar->getEvent(
                (string) $args['calendar_id'],
                (string) $args['event_id'],
                $scopes,
                $hidden
            )),
            'create_event' => $this->calendarEvent($this->calendar->createEvent(
                (string) $args['calendar_id'],
                $args,
                $scopes,
                $hidden
            )),
            'update_event' => $this->calendarEvent($this->calendar->updateEvent(
                (string) $args['calendar_id'],
                (string) $args['event_id'],
                $args,
                $scopes,
                $hidden
            )),
            'delete_event' => ['deleted' => $this->calendar->deleteEvent(
                (string) $args['calendar_id'],
                (string) $args['event_id'],
                $scopes,
                $hidden
            )],
            default => ['error' => 'calendar_not_permitted'],
        };
        if (
            in_array($name, ['create_event', 'update_event'], true)
            && !isset($result['error'])
            || $name === 'delete_event' && ($result['deleted'] ?? false) === true
        ) {
            $this->activity->record($ctx->userId, 'calendar', 'ok');
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function dispatchDirectory(string $name, array $args, ToolContext $ctx): array
    {
        $scopes = $ctx->scopes;
        $hidden = $ctx->hiddenAddressBooks;
        $result = match ($name) {
            'list_address_books' => ['address_books' => $this->directory->listBooks($scopes, $hidden)],
            'list_address_book_contacts' => ['contacts' => $this->directory->listBookContacts(
                (string) $args['book_id'],
                $scopes,
                $hidden,
                isset($args['limit']) ? (int) $args['limit'] : 25,
                isset($args['offset']) ? (int) $args['offset'] : 0
            )],
            'search_address_books' => ['contacts' => $this->directory->searchBooks(
                (string) $args['query'],
                $this->stringOrNull($args['book_id'] ?? null),
                $scopes,
                $hidden,
                isset($args['limit']) ? (int) $args['limit'] : 25,
                isset($args['offset']) ? (int) $args['offset'] : 0
            )],
            default => ['contacts' => []],
        };
        $this->activity->record($ctx->userId, 'contacts.directory', 'ok');

        return $result;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
