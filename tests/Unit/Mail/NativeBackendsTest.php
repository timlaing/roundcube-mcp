<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Mail;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Config;
use RoundcubeMcp\Contacts\ContactService;
use RoundcubeMcp\Contacts\NativeContactBackend;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Mail\NativeAttachmentBackend;
use RoundcubeMcp\Mail\NativeDraftBackend;
use RoundcubeMcp\Mail\NativeMailBackend;
use RoundcubeMcp\Mail\NativeMutationBackend;

final class NativeBackendsTest extends TestCase
{
    protected function setUp(): void
    {
        \rcmail::get_instance()->storage = new \rcube_imap();
        \rcmail::get_instance()->book = new \rcube_addressbook();
        \rcmail::get_instance()->user->identity = (object) ['email' => 'alice@example.test'];
        \rcube_smtp::$sent = false;
    }

    public function testNativeMailBackendReads(): void
    {
        $rcmail = \rcmail::get_instance();
        $header = (object) [
            'uid' => 1,
            'from' => 'bob@example.test',
            'to' => 'alice@example.test',
            'subject' => 'Synthetic subject',
            'date' => 'Mon, 28 Dec 2026 00:00:00 +0000',
        ];
        $rcmail->storage->headers = [$header];
        $rcmail->storage->message = (object) [
            'parts' => [(object) [
                'mime_id' => '2',
                'filename' => 'note.txt',
                'mimetype' => 'text/plain',
                'disposition' => 'attachment',
                'size' => 10,
            ]],
        ];

        $backend = new NativeMailBackend(262144);
        self::assertSame([['id' => 'INBOX', 'name' => 'INBOX', 'role' => ''], ['id' => 'Private', 'name' => 'Private', 'role' => '']], $backend->listFolders());
        self::assertSame(['messages' => 2, 'unread' => 1], $backend->getFolderStatus('INBOX'));
        self::assertNull($backend->getFolderStatus(''));
        self::assertCount(2, $backend->listMessages('INBOX', 25, 0));
        self::assertCount(2, $backend->searchMessages(['INBOX'], ['subject' => 'Synthetic'], 25, 0));
        self::assertSame([], $backend->searchMessages([], [], 25, 0));

        $id = 'SU5CT1g=:1:1';
        $message = $backend->getMessage($id);
        self::assertSame('Synthetic subject', $message['subject']);
        self::assertSame('synthetic part body', $message['text']);
        self::assertNull($backend->getMessage('invalid'));
        self::assertNotEmpty($backend->getThread($id, 10));
        self::assertSame([], $backend->getThread('invalid', 10));

        $attachments = new NativeAttachmentBackend();
        self::assertCount(1, $attachments->listAttachments($id));
        self::assertSame([], $attachments->listAttachments('invalid'));
        self::assertSame('synthetic part body', $attachments->readPart($id, '2', 1000)['content']);
        self::assertNull($attachments->readPart($id, 'bad', 1000));

        // Object/array folder descriptors and identities.
        $rcmail->storage->folders = [
            (object) ['name' => 'INBOX', 'folder' => 'INBOX', 'special' => 'inbox'],
            ['name' => 'Work', 'folder' => 'Work', 'special' => ''],
            null,
        ];
        $rcmail->user->identities = [
            (object) ['ID' => '1', 'email' => 'alice@example.test', 'name' => 'Alice'],
            ['ID' => '2', 'email' => 'bob@example.test', 'name' => 'Bob'],
            ['ID' => '3', 'name' => 'No email'],
        ];
        self::assertCount(2, $backend->listFolders());
        self::assertCount(2, $backend->listIdentities());
        self::assertSame([], $backend->listMessages('', 25, 0));
        self::assertCount(1, $backend->searchMessages(['INBOX'], ['subject' => 'Synthetic', 'from' => 'bob', 'to' => 'alice'], 1, 0));

        // Thread with subject and empty header object.
        $rcmail->storage->headers = [$header, (object) []];
        $rcmail->storage->message = null;
        self::assertNotEmpty($backend->getThread($id, 10));
        $rcmail->storage->message = (object) ['parts' => []];
        self::assertSame([], $attachments->listAttachments($id));
    }

    public function testNativeDraftsMutationsAndContacts(): void
    {
        $drafts = new NativeDraftBackend(Config::fromArray([]));
        $saved = $drafts->saveDraft(['to' => 'bob@example.test', 'subject' => 'Hi', 'text' => 'Body']);
        self::assertNotNull($saved);
        self::assertSame('bob@example.test', $drafts->getDraft($saved['id'])['to']);
        self::assertNotNull($drafts->updateDraft($saved['id'], ['subject' => 'Updated']));
        self::assertTrue($drafts->sendDraft($saved['id']));
        self::assertTrue(\rcube_smtp::$sent);
        self::assertFalse($drafts->sendDraft('invalid'));

        $mutations = new NativeMutationBackend();
        self::assertSame(['SU5CT1g=:1:1' => true], $mutations->setFlags(['SU5CT1g=:1:1'], ['Seen'], []));
        self::assertSame(['SU5CT1g=:1:1' => true], $mutations->moveMessages(['SU5CT1g=:1:1'], 'Trash'));
        self::assertSame('Inbox/New', $mutations->createFolder('Inbox', 'New'));
        self::assertTrue($mutations->renameFolder('INBOX', 'Renamed'));
        self::assertTrue($mutations->moveFolder('INBOX/One', 'Trash'));

        $policy = new GrantPolicy();
        $contacts = new ContactService(new NativeContactBackend(), $policy);
        self::assertNotNull($contacts->saveContact(null, ['name' => 'Synthetic', 'email' => 'alice@example.test'], ['contacts.write']));
        self::assertCount(1, $contacts->listContacts(['contacts.read']));
        self::assertCount(1, $contacts->searchContacts('Synthetic', ['contacts.read']));
        self::assertNotNull($contacts->getContact('9', ['contacts.read']));
        self::assertTrue($contacts->deleteContact('9', ['contacts.write']));
    }

    public function testNativeMutationBranches(): void
    {
        $mutations = new NativeMutationBackend();
        self::assertFalse($mutations->renameFolder('', 'X'));
        self::assertFalse($mutations->renameFolder('INBOX', ''));
        self::assertFalse($mutations->moveFolder('', 'Trash'));
        self::assertTrue($mutations->moveFolder('INBOX/One', ''));
        self::assertSame('New', $mutations->createFolder('', 'New'));
        // empty flag is skipped
        self::assertSame(['SU5CT1g=:1:1' => true], $mutations->setFlags(['SU5CT1g=:1:1'], [''], ['Seen']));
    }

    public function testNativeDraftFallback(): void
    {
        $storage = new class extends \rcube_imap {
            public function get_raw_body(int|string $uid): string|false
            {
                return "To: bob@example.test\\r\\nSubject: Synthetic\\r\\n\\r\\nSynthetic body";
            }

            public function save_message(string $folder, mixed &$message, string $headers = '', bool $is_file = false, array $flags = [], mixed $date = null, bool $binary = false): int|false
            {
                return 42;
            }

            public function move_message(array|string $uids, string $folder, ?string $from = null): bool
            {
                return true;
            }
        };
        \rcmail::get_instance()->storage = $storage;
        \rcmail::get_instance()->user->identity = (object) ['email' => 'alice@example.test'];
        \rcube_smtp::$sent = false;

        $drafts = new NativeDraftBackend(Config::fromArray([]));
        $saved = $drafts->saveDraft(['to' => 'bob@example.test', 'subject' => 'Hi', 'text' => 'Body']);
        self::assertNotNull($saved);
        self::assertSame('bob@example.test', $drafts->getDraft($saved['id'])['to']);
        self::assertNotNull($drafts->updateDraft($saved['id'], ['subject' => 'Updated']));
        self::assertTrue($drafts->sendDraft($saved['id']));
    }

    public function testNativeAttachmentStructureParts(): void
    {
        $rcmail = \rcmail::get_instance();
        $id = 'SU5CT1g=:1:1';
        $rcmail->storage->message = (object) [
            'structure' => (object) [
                'parts' => [
                    (object) [
                        'mime_id' => '2',
                        'filename' => 'note.txt',
                        'mimetype' => 'text/plain',
                        'disposition' => 'attachment',
                        'size' => 10,
                    ],
                    (object) ['mime_id' => '3'],
                    'not-an-object',
                ],
            ],
        ];

        $attachments = new NativeAttachmentBackend();
        self::assertCount(1, $attachments->listAttachments($id));
        self::assertSame('synthetic part body', $attachments->readPart($id, '2', 1000)['content']);
        self::assertNull($attachments->readPart($id, '9', 1000));

        $rcmail->storage->message = (object) [
            'parts' => [
                (object) ['mime_id' => '4', 'filename' => '', 'mimetype' => 'text/plain', 'disposition' => 'inline', 'size' => 1],
            ],
        ];
        self::assertSame([], $attachments->listAttachments($id));
    }
    public function testNativeMutationInvalidRef(): void
    {
        $mutations = new NativeMutationBackend();
        self::assertSame(['bad' => false], $mutations->setFlags(['bad'], ['Seen'], []));
        self::assertSame(['bad' => false], $mutations->moveMessages(['bad'], 'Trash'));
    }
}
