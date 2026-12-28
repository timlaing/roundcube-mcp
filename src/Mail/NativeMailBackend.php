<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

use RuntimeException;

/**
 * Native Roundcube IMAP adapter for read-only mailbox operations (R07).
 *
 * Uses rcube_imap::get_message_headers() and get_message_part(), both of which
 * use BODY.PEEK/BINARY.PEEK and therefore never mark messages as Seen.
 */
final class NativeMailBackend implements MailBackend
{
    public function __construct(private readonly int $maxBodyBytes = 262144)
    {
    }

    public function listFolders(): array
    {
        $out = [];
        foreach ($this->storage()->list_folders() as $folder) {
            if (is_string($folder)) {
                $out[] = ['id' => $folder, 'name' => $folder, 'role' => ''];
                continue;
            }
            if (!is_object($folder) && !is_array($folder)) {
                continue;
            }
            $name = (string) ($this->field($folder, 'name') ?? '');
            $id = (string) ($this->field($folder, 'folder') ?? $name);
            $special = $this->field($folder, 'special') ?? '';
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'name' => $name !== '' ? $name : $id,
                'role' => is_string($special) ? $special : '',
            ];
        }

        return $out;
    }

    public function getFolderStatus(string $folderId): ?array
    {
        if ($folderId === '') {
            return null;
        }

        return [
            'messages' => $this->storage()->count($folderId, 'ALL'),
            'unread' => $this->storage()->count($folderId, 'UNSEEN'),
        ];
    }

    public function listMessages(string $folderId, int $limit, int $offset, ?bool $unread = null): array
    {
        return $this->headers($folderId, $unread === true ? 'UNSEEN' : 'ALL', $limit, $offset);
    }

    public function searchMessages(array $folders, array $criteria, int $limit, int $offset): array
    {
        $search = 'ALL';
        foreach (['from' => 'FROM', 'to' => 'TO', 'subject' => 'SUBJECT'] as $key => $imapKey) {
            $value = $criteria[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $escaped = str_replace(['"', '\\'], '', trim($value));
                $search .= ' ' . $imapKey . ' "' . mb_substr($escaped, 0, 200) . '"';
            }
        }

        $out = [];
        foreach ($folders as $folderId) {
            $rows = $this->headers($folderId, $search, $limit, $offset);
            foreach ($rows as $row) {
                $out[] = $row;
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }

        return $out;
    }

    public function getMessage(string $messageId): ?array
    {
        $ref = $this->parseRef($messageId);
        if ($ref === null) {
            return null;
        }

        $header = $this->headerObject($ref['folder'], $ref['uid']);
        if ($header === null) {
            return null;
        }

        $body = $this->storage()->get_message_part($ref['uid'], 1, null, null, null, false, $this->maxBodyBytes, true);

        return [
            'id' => $messageId,
            'from' => $this->headerValue($header, 'from'),
            'to' => $this->headerValue($header, 'to'),
            'subject' => $this->headerValue($header, 'subject'),
            'date' => $this->headerValue($header, 'date'),
            'text' => is_string($body) ? mb_substr($body, 0, $this->maxBodyBytes) : '',
            'truncated' => is_string($body) && strlen($body) >= $this->maxBodyBytes,
        ];
    }

    public function getThread(string $messageId, int $limit): array
    {
        $message = $this->getMessage($messageId);
        if ($message === null) {
            return [];
        }

        // Best-effort single-folder thread by Subject; no global indexing.
        $ref = $this->parseRef($messageId);
        if ($ref === null) {
            return [];
        }

        $subject = (string) ($message['subject'] ?? '');
        if ($subject === '') {
            return [$message];
        }

        $clean = str_replace(['"', '\\'], '', mb_substr($subject, 0, 200));
        $rows = $this->headers($ref['folder'], 'SUBJECT "' . $clean . '"', $limit, 0);
        $out = [];
        foreach ($rows as $row) {
            if ($row['id'] === $messageId) {
                array_unshift($out, $message);
            } else {
                $out[] = $row;
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out === [] ? [$message] : $out;
    }

    public function listIdentities(): array
    {
        $rcmail = \rcmail::get_instance();
        $identities = $rcmail->user->identities ?? [];
        $out = [];
        foreach ($identities as $identity) {
            if (!is_object($identity) && !is_array($identity)) {
                continue;
            }
            $email = (string) ($this->field($identity, 'email') ?? '');
            if ($email === '') {
                continue;
            }
            $out[] = [
                'id' => (string) ($this->field($identity, 'ID') ?? ''),
                'email' => $email,
                'name' => (string) ($this->field($identity, 'name') ?? ''),
            ];
        }

        return $out;
    }

    private function headerObject(string $folder, int $uid): ?object
    {
        $header = $this->storage()->get_message_headers($uid, $folder, true);

        return is_object($header) ? $header : null;
    }

    private function headerValue(object $header, string $key): string
    {
        $value = $header->{$key} ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function headers(string $folder, string $search, int $limit, int $offset): array
    {
        if ($folder === '') {
            return [];
        }

        $uids = $this->storage()->search($folder, $search)->get();
        $uidvalidity = '1';

        $uids = array_map('intval', $uids);
        $slice = array_slice($uids, max(0, $offset), max(1, min(100, $limit)));
        $out = [];
        foreach ($slice as $uid) {
            $header = $this->headerObject($folder, $uid);
            if ($header === null) {
                continue;
            }
            $out[] = [
                'id' => $this->makeRef($folder, $uidvalidity, $uid),
                'from' => $this->headerValue($header, 'from'),
                'to' => $this->headerValue($header, 'to'),
                'subject' => $this->headerValue($header, 'subject'),
                'date' => $this->headerValue($header, 'date'),
            ];
        }

        return $out;
    }

    private function makeRef(string $folder, string $uidvalidity, int $uid): string
    {
        return rtrim(strtr(base64_encode($folder), '+/', '-_'), '=') . ':' . $uidvalidity . ':' . $uid;
    }

    /**
     * @return array{folder: string, uid: int}|null
     */
    private function parseRef(string $messageId): ?array
    {
        $parts = explode(':', $messageId);
        if (count($parts) !== 3 || $parts[2] === '' || ctype_digit($parts[2]) === false) {
            return null;
        }

        $folder = base64_decode(strtr($parts[0], '-_', '+/'), true);

        return is_string($folder) && $folder !== '' ? ['folder' => $folder, 'uid' => (int) $parts[2]] : null;
    }

    /**
     * @param object|array<string, mixed> $source
     */
    private function field(object|array $source, string $key): mixed
    {
        return is_array($source) ? ($source[$key] ?? null) : ($source->{$key} ?? null);
    }

    private function storage(): \rcube_imap
    {
        return \rcmail::get_instance()->get_storage();
    }
}
