<?php

declare(strict_types=1);

namespace RoundcubeMcp\Mail;

/**
 * Native Roundcube IMAP adapter for bounded message/folder management (R10).
 */
final class NativeMutationBackend implements MutationBackend
{
    public function setFlags(array $messageIds, array $add, array $remove): array
    {
        $storage = $this->storage();
        $results = [];

        foreach ($messageIds as $messageId) {
            $ref = $this->parseRef($messageId);
            if ($ref === null) {
                $results[$messageId] = false;
                continue;
            }

            $flags = $this->buildFlags($add, $remove);
            $ok = $flags !== [];
            $ok = $this->applyFlags($storage, (string) $ref['uid'], $ref['folder'], $flags) && $ok;
            $results[$messageId] = $ok;
        }

        return $results;
    }

    public function moveMessages(array $messageIds, string $destination): array
    {
        $storage = $this->storage();
        $results = [];

        foreach ($messageIds as $messageId) {
            $ref = $this->parseRef($messageId);
            $results[$messageId] = $ref !== null
                && $storage->move_message((string) $ref['uid'], $destination, $ref['folder']);
        }

        return $results;
    }

    public function createFolder(string $parent, string $name): ?string
    {
        $path = $parent === '' ? $name : $parent . '/' . $name;

        return $this->storage()->create_folder($path) ? $path : null;
    }

    public function renameFolder(string $folderId, string $newName): bool
    {
        if ($folderId === '' || $newName === '') {
            return false;
        }

        $parent = strrpos($folderId, '/');
        $destination = $parent === false ? $newName : substr($folderId, 0, $parent + 1) . $newName;

        return $this->storage()->rename_folder($folderId, $destination);
    }

    public function moveFolder(string $folderId, string $newParent): bool
    {
        if ($folderId === '') {
            return false;
        }

        $delimiter = '/';
        $name = substr($folderId, strrpos($folderId, $delimiter) === false ? 0 : strrpos($folderId, $delimiter) + 1);
        $destination = $newParent === '' ? $name : $newParent . $delimiter . $name;

        return $this->storage()->rename_folder($folderId, $destination);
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
     * @param array<int, mixed> $add
     * @param array<int, mixed> $remove
     * @return list<string>
     */
    private function buildFlags(array $add, array $remove): array
    {
        $flags = [];
        foreach ($add as $flag) {
            $flags[] = $flag === 'Unseen' ? '-Seen' : '+' . $flag;
        }
        foreach ($remove as $flag) {
            $flags[] = '-' . $flag;
        }

        return $flags;
    }

    /**
     * @param list<string> $flags
     */
    private function applyFlags(\rcube_imap $storage, string $uid, string $folder, array $flags): bool
    {
        $ok = true;
        foreach ($flags as $flag) {
            $flag = trim($flag);
            if ($flag === '') {
                continue;
            }
            $roundcubeFlag = $this->roundcubeFlag($flag);
            if (!$storage->set_flag($uid, $roundcubeFlag, $folder)) {
                $ok = false;
            }
        }

        return $ok;
    }

    private function roundcubeFlag(string $flag): string
    {
        if (str_starts_with($flag, '+')) {
            return substr($flag, 1);
        }
        if (str_starts_with($flag, '-')) {
            return 'UN' . substr($flag, 1);
        }

        return $flag;
    }

    private function storage(): \rcube_imap
    {
        return \rcmail::get_instance()->get_storage();
    }
}
