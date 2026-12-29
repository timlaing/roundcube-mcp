<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Audit;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Audit\Activity;
use RoundcubeMcp\Storage\Repository;
use RoundcubeMcp\Tests\Support\FakeDbState;

final class ActivityTest extends TestCase
{
    public function testRecordRecentAndPurge(): void
    {
        \rcube_db::$state = new FakeDbState();
        $activity = new Activity(new Repository(static fn (): \rcube_db => new \rcube_db()));

        $activity->record('', 'connect');
        $activity->record('1', 'not.an.action');
        $activity->record('1', 'connect', 'ok', 'codex');
        $activity->record('2', 'connect', 'ok', 'codex');

        $recent = $activity->recent('1');
        self::assertCount(1, $recent);
        self::assertSame('connect', $recent[0]['action']);
        self::assertSame('codex', $recent[0]['client_id']);
        self::assertArrayNotHasKey('body', $recent[0]);
        self::assertSame([], $activity->recent(''));

        $activity->purgeOlderThan('', 90);
        $activity->purgeOlderThan('1', 90);
        self::assertCount(1, $activity->recent('1'));

        \rcube_db::$state->rows['roundcube_mcp_activity'][0]['created_at'] = '2000-01-01 00:00:00';
        $activity->purgeOlderThan('1', 90);
        self::assertSame([], $activity->recent('1'));
    }
}
