<?php

declare(strict_types=1);

namespace RoundcubeMcp\Audit;

use RoundcubeMcp\Storage\Repository;

/**
 * Metadata-only activity recording and retention (roadmap R06).
 *
 * Never stores message bodies, subjects, addresses, attachment names, tokens
 * or any other user content. Only bounded enum-like action/outcome strings.
 */
final class Activity
{
    private const ACTIONS = [
        'connect', 'token', 'revoke', 'consent', 'credential',
        'mail.read', 'mail.write', 'mail.send', 'contacts', 'contacts.directory', 'calendar', 'attachment',
    ];
    private const OUTCOMES = ['ok', 'denied', 'error'];

    public function __construct(private readonly Repository $repository)
    {
    }

    /**
     * Record a bounded metadata event.
     */
    public function record(string $userId, string $action, string $outcome = 'ok', ?string $clientId = null): void
    {
        if ($userId === '' || !in_array($action, self::ACTIONS, true) || !in_array($outcome, self::OUTCOMES, true)) {
            return;
        }

        $db = $this->repository->db();
        $db->query(
            'INSERT INTO ' . $db->table_name('roundcube_mcp_activity')
            . ' (user_id, client_id, action, outcome, created_at) VALUES (?, ?, ?, ?, ?)',
            $userId,
            $clientId,
            $action,
            $outcome,
            date('Y-m-d H:i:s')
        );
    }

    /**
     * Recent metadata-only activity for a single user.
     *
     * @return list<array{action: string, outcome: string, client_id: string, created_at: string}>
     */
    public function recent(string $userId, int $limit = 25): array
    {
        if ($userId === '') {
            return [];
        }

        $limit = max(1, min(100, $limit));
        $db = $this->repository->db();
        $result = $db->query(
            'SELECT action, outcome, client_id, created_at FROM '
            . $db->table_name('roundcube_mcp_activity')
            . ' WHERE user_id = ? ORDER BY id DESC LIMIT ?',
            $userId,
            $limit
        );

        if (!$result) {
            return [];
        }

        $rows = [];
        while ($row = $db->fetch_assoc($result)) {
            $rows[] = [
                'action' => (string) ($row['action'] ?? ''),
                'outcome' => (string) ($row['outcome'] ?? ''),
                'client_id' => (string) ($row['client_id'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * Delete activity older than the retention window for the given user.
     */
    public function purgeOlderThan(string $userId, int $retentionDays): void
    {
        if ($userId === '' || $retentionDays < 1) {
            return;
        }

        $cutoff = date('Y-m-d H:i:s', time() - ($retentionDays * 86400));
        $db = $this->repository->db();
        $db->query(
            'DELETE FROM ' . $db->table_name('roundcube_mcp_activity')
            . ' WHERE user_id = ? AND created_at < ?',
            $userId,
            $cutoff
        );
    }
}
