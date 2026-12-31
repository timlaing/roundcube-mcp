<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mcp;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Audit\Activity;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;
use RoundcubeMcp\Contacts\ContactBackend;
use RoundcubeMcp\Contacts\ContactService;
use RoundcubeMcp\Mail\AttachmentBackend;
use RoundcubeMcp\Mail\AttachmentService;
use RoundcubeMcp\Mail\DraftBackend;
use RoundcubeMcp\Mail\DraftService;
use RoundcubeMcp\Mail\FolderService;
use RoundcubeMcp\Mail\MailBackend;
use RoundcubeMcp\Mail\MailService;
use RoundcubeMcp\Mail\MutationBackend;
use RoundcubeMcp\Mail\MutationService;
use RoundcubeMcp\Mcp\ToolContext;
use RoundcubeMcp\Mcp\ToolExecutor;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class ToolExecutorTest extends TestCase
{
    public function testAllTwentySixToolsDispatchThroughPolicy(): void
    {
        \rcube_db::$state = new FakeDbState();
        $config = Config::fromArray([
            'roundcube_mcp_allow_attachments' => true,
            'roundcube_mcp_allow_send' => true,
            'roundcube_mcp_read_only' => false,
        ]);
        $policy = new GrantPolicy();
        $mail = new class implements MailBackend {
            public function listFolders(): array
            {
                return [['id' => 'INBOX', 'name' => 'INBOX', 'role' => 'inbox']];
            }

            public function getFolderStatus(string $folderId): ?array
            {
                return ['messages' => 1, 'unread' => 0];
            }

            public function listMessages(string $folderId, int $limit, int $offset, ?bool $unread = null): array
            {
                return [['id' => 'SU5CT1g=:1:1', 'subject' => 'Synthetic']];
            }

            public function searchMessages(array $folders, array $criteria, int $limit, int $offset): array
            {
                return [['id' => 'SU5CT1g=:1:2', 'subject' => 'Found']];
            }

            public function getMessage(string $messageId): ?array
            {
                return ['id' => $messageId, 'subject' => 'Synthetic', 'text' => 'Body'];
            }

            public function getThread(string $messageId, int $limit): array
            {
                return [['id' => $messageId]];
            }

            public function listIdentities(): array
            {
                return [['id' => '1', 'email' => 'alice@example.test']];
            }
        };
        $attachments = new class implements AttachmentBackend {
            public function listAttachments(string $messageId): array
            {
                return [['part_id' => '2', 'filename' => 'note.txt', 'mime_type' => 'text/plain', 'size' => 10]];
            }

            public function readPart(string $messageId, string $partId, int $maxBytes): ?array
            {
                return ['content' => 'synthetic text', 'mime_type' => 'text/plain'];
            }
        };
        $drafts = new class implements DraftBackend {
            public function saveDraft(array $draft): ?array
            {
                return ['id' => 'SU5CT1g=:1:99'];
            }

            public function getDraft(string $draftId): ?array
            {
                return ['id' => $draftId, 'to' => 'bob@example.test', 'subject' => 'Hi', 'text' => 'Body'];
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
        $mutations = new class implements MutationBackend {
            public function setFlags(array $messageIds, array $add, array $remove): array
            {
                return array_fill_keys($messageIds, true);
            }

            public function moveMessages(array $messageIds, string $destination): array
            {
                return array_fill_keys($messageIds, true);
            }

            public function createFolder(string $parent, string $name): ?string
            {
                return $name;
            }

            public function renameFolder(string $folderId, string $newName): bool
            {
                return true;
            }

            public function moveFolder(string $folderId, string $newParent): bool
            {
                return true;
            }
        };
        $contacts = new class implements ContactBackend {
            public function listContacts(int $limit, int $offset): array
            {
                return [['id' => '9', 'name' => 'Synthetic']];
            }

            public function searchContacts(string $query, int $limit, int $offset): array
            {
                return [['id' => '9', 'name' => $query]];
            }

            public function getContact(string $contactId): ?array
            {
                return ['id' => $contactId, 'name' => 'Synthetic'];
            }

            public function saveContact(?string $contactId, array $data): ?array
            {
                return ['id' => $contactId ?? '9'] + $data;
            }

            public function deleteContact(string $contactId): bool
            {
                return true;
            }
        };

        $repo = new Repository(static fn (): \rcube_db => new \rcube_db());
        $activity = new Activity($repo);
        $executor = new ToolExecutor(
            $policy,
            new FolderService($mail, $policy),
            new MailService($mail, $policy),
            new AttachmentService($attachments, $policy, $config),
            new DraftService($drafts, $policy, $config),
            new MutationService($mutations, $policy),
            new ContactService($contacts, $policy),
            $repo,
            $activity
        );
        $ctx = new ToolContext(
            '1',
            [
                'mail.read', 'folders.read', 'mail.write', 'mail.send',
                'folders.write', 'contacts.read', 'contacts.write',
            ],
            ['INBOX', 'Trash'],
            ['Private']
        );

        $mid = 'SU5CT1g=:1:1';
        $calls = [
            ['list_folders', []],
            ['get_folder_status', ['folder_id' => 'INBOX']],
            ['list_messages', ['folder_id' => 'INBOX']],
            ['list_messages', ['folder_id' => 'INBOX', 'limit' => 5, 'offset' => 1]],
            ['search_messages', ['folders' => ['INBOX']]],
            ['get_message', ['message_id' => $mid]],
            ['get_thread', ['message_id' => $mid]],
            ['list_identities', []],
            ['list_attachments', ['message_id' => $mid]],
            ['extract_attachment_text', ['message_id' => $mid, 'part_id' => '2']],
            ['download_attachment', ['message_id' => $mid, 'part_id' => '2']],
            ['create_draft', ['to' => 'bob@example.test', 'subject' => 'Hi', 'text' => 'Body']],
            ['update_draft', ['draft_id' => $mid, 'to' => 'bob@example.test', 'subject' => 'Hi', 'text' => 'Body']],
            ['reply_draft', ['message_id' => $mid, 'text' => 'Reply']],
            ['forward_draft', ['message_id' => $mid, 'to' => 'bob@example.test']],
            ['send_draft', ['draft_id' => $mid]],
            ['set_message_flags', ['message_ids' => [$mid], 'add' => ['Flagged']]],
            ['move_messages', ['message_ids' => [$mid], 'destination' => 'Trash']],
            ['trash_messages', ['message_ids' => [$mid]]],
            ['create_folder', ['name' => 'New']],
            ['rename_folder', ['folder_id' => 'INBOX', 'name' => 'Renamed']],
            ['move_folder', ['folder_id' => 'INBOX', 'parent' => 'Trash']],
            ['list_contacts', []],
            ['search_contacts', ['query' => 'Synthetic']],
            ['get_contact', ['contact_id' => '9']],
            ['save_contact', ['name' => 'Synthetic', 'email' => 'alice@example.test']],
            ['delete_contact', ['contact_id' => '9']],
        ];

        self::assertCount(27, $calls);
        foreach ($calls as [$name, $args]) {
            $result = $executor->execute($name, $args, $ctx);
            self::assertIsArray($result, $name);
            self::assertArrayNotHasKey('error', $result, $name);
        }

        // Rate limit on send cap.
        $repo->db()->query(
            'INSERT INTO roundcube_mcp_activity (user_id, client_id, action, outcome, created_at) VALUES (?, ?, ?, ?, ?)',
            '1',
            'codex',
            'mail.send',
            'ok',
            date('Y-m-d H:i:s')
        );
        $cappedConfig = Config::fromArray([
            'roundcube_mcp_read_only' => false,
            'roundcube_mcp_allow_send' => true,
            'roundcube_mcp_send_limit_per_hour' => 1,
        ]);
        $cappedExecutor = new ToolExecutor(
            $policy,
            new FolderService($mail, $policy),
            new MailService($mail, $policy),
            new AttachmentService($attachments, $policy, $config),
            new DraftService($drafts, $policy, $cappedConfig),
            new MutationService($mutations, $policy),
            new ContactService($contacts, $policy),
            $repo,
            $activity
        );
        self::assertSame(['sent' => false], $cappedExecutor->execute('send_draft', ['draft_id' => $mid], $ctx));
    }
}
