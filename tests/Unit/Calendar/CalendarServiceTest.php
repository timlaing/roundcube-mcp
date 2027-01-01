<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Calendar;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Calendar\CalendarBackend;
use RoundcubeMcp\Calendar\CalendarService;
use RoundcubeMcp\Config;

final class CalendarServiceTest extends TestCase
{
    public function testScopesAdminSwitchAndHiddenCalendars(): void
    {
        $backend = $this->backend();
        $policy = new GrantPolicy();
        $service = new CalendarService($backend, $policy, Config::fromArray([]));

        self::assertSame([], $service->listCalendars(['mail.read'], []));
        self::assertSame([], $service->listEvents('cal1', ['mail.read'], []));

        $read = ['calendar.read'];
        self::assertFalse($service->calendarAllowed('unknown', []));
        self::assertSame(['cal1', 'hidden'], array_column($service->listCalendars($read, []), 'id'));
        self::assertSame(['cal1'], array_column($service->listCalendars($read, ['hidden']), 'id'));
        self::assertCount(1, $service->listEvents('cal1', $read, []));
        self::assertSame([], $service->listEvents('hidden', $read, ['hidden']));
        self::assertSame([], $service->listEvents('cal1', $read, ['cal1']));
        self::assertNull($service->getEvent('hidden', 'e1', $read, ['hidden']));

        // Cross-calendar search must only enumerate permitted calendars.
        $backend->searchCalls = [];
        self::assertCount(1, $service->searchEvents('Synthetic', null, $read, ['hidden']));
        self::assertSame(['cal1'], $backend->searchCalls);
        self::assertSame([], $service->searchEvents('Synthetic', 'hidden', $read, ['hidden']));

        $disabled = new CalendarService($backend, $policy, Config::fromArray(['roundcube_mcp_allow_calendar' => false]));
        self::assertSame([], $disabled->listCalendars($read, []));

        $readOnly = new CalendarService($backend, $policy, Config::fromArray(['roundcube_mcp_read_only' => true]));
        self::assertNull($readOnly->createEvent('cal1', $this->eventData(), ['calendar.write'], []));

        $adminHidden = new CalendarService(
            $backend,
            $policy,
            Config::fromArray(['roundcube_mcp_hidden_calendars' => ['cal1']])
        );
        self::assertSame(['hidden'], array_column($adminHidden->listCalendars($read, []), 'id'));
        self::assertSame('hidden', $adminHidden->searchEvents('Synthetic', null, $read, [])[0]['calendar_id']);
    }

    public function testCreateUpdateDeleteValidation(): void
    {
        $backend = $this->backend();
        $service = new CalendarService($backend, new GrantPolicy(), Config::fromArray([]));
        $write = ['calendar.read', 'calendar.write'];

        self::assertNull($service->createEvent('cal1', ['title' => ''], $write, []));
        self::assertNull($service->createEvent('cal1', ['title' => 'Dated', 'start' => 'not-a-date', 'end' => '2027-01-01T11:00:00+00:00'], $write, []));
        self::assertNull($service->createEvent('cal1', array_merge($this->eventData(), ['end' => '2026-01-01T09:00:00Z']), $write, []));
        self::assertNull($service->createEvent('cal1', array_merge($this->eventData(), ['end' => '2028-02-01T09:00:00Z']), $write, []));
        self::assertNotNull($service->createEvent('cal1', $this->eventData(), $write, []));
        self::assertSame('Clean', $backend->created['title']);

        // Partial update whose merged interval becomes inverted must be rejected.
        self::assertNull($service->updateEvent('cal1', 'e1', ['start' => '2027-01-11T10:00:00+00:00'], $write, []));
        self::assertNull($service->updateEvent('cal1', 'e1', ['all_day' => 'yes'], $write, []));
        self::assertNull($service->updateEvent('cal1', 'e1', [], $write, []));
        self::assertNotNull($service->updateEvent('cal1', 'e1', ['title' => 'Updated'], $write, []));
        self::assertFalse($service->deleteEvent('hidden', 'e1', $write, []));
        self::assertTrue($service->deleteEvent('cal1', 'e1', $write, []));
    }

    public function testRangeBoundsAndDateParsing(): void
    {
        $backend = $this->backend();
        $service = new CalendarService($backend, new GrantPolicy(), Config::fromArray([]));
        $read = ['calendar.read'];

        self::assertSame([], $service->listEvents('cal1', $read, [], 25, 0, 'not-a-date'));
        self::assertSame([], $service->listEvents('cal1', $read, [], 25, 0, '2026-02-30'));
        self::assertSame([], $service->listEvents('cal1', $read, [], 25, 0, null, '2100-01-01'));
        self::assertSame([], $service->listEvents('cal1', $read, [], 25, 0, '2027-01-01', '2026-01-01'));
        self::assertCount(1, $service->listEvents('cal1', $read, [], 500, 0, '2026-01-01', '2026-01-31'));
        self::assertSame('2026-01-01', substr((string) $backend->lastStart, 0, 10));
        self::assertSame('2026-01-31', substr((string) $backend->lastEnd, 0, 10));
        self::assertNotNull($backend->lastStart);
    }

    /**
     * @return CalendarBackend&object{created: ?array<string, mixed>, lastStart: ?string, lastEnd: ?string, searchCalls: list<string>}
     */
    private function backend(): CalendarBackend
    {
        return new class implements CalendarBackend {
            /** @var array<string, mixed>|null */
            public ?array $created = null;
            public ?string $lastStart = null;
            public ?string $lastEnd = null;
            /** @var list<string> */
            public array $searchCalls = [];

            public function listCalendars(): array
            {
                return [
                    ['id' => 'cal1', 'name' => 'Personal', 'readonly' => false],
                    ['id' => 'hidden', 'name' => 'Hidden', 'readonly' => false],
                ];
            }

            public function listEvents(
                string $calendarId,
                int $limit,
                int $offset,
                ?string $start = null,
                ?string $end = null
            ): array {
                $this->lastStart = $start;
                $this->lastEnd = $end;

                return [['id' => 'e1', 'calendar_id' => $calendarId, 'title' => 'Synthetic']];
            }

            /**
             * @param string|array<int, string>|null $calendarId
             * @return list<array<string, mixed>>
             */
            public function searchEvents(
                string $query,
                string|array|null $calendarId,
                int $limit,
                int $offset,
                ?string $start = null,
                ?string $end = null
            ): array {
                $this->searchCalls = is_array($calendarId) ? $calendarId : (is_string($calendarId) ? [$calendarId] : []);
                if ($calendarId === 'hidden' || (is_array($calendarId) && in_array('hidden', $calendarId, true))) {
                    return [['id' => 'e-hidden', 'calendar_id' => 'hidden', 'title' => $query]];
                }

                return [['id' => 'e1', 'calendar_id' => 'cal1', 'title' => $query]];
            }

            public function getEvent(string $calendarId, string $eventId): ?array
            {
                return [
                    'id' => $eventId,
                    'calendar_id' => $calendarId,
                    'title' => 'Synthetic',
                    'start' => '2027-01-10T10:00:00+00:00',
                    'end' => '2027-01-10T11:00:00+00:00',
                    'all_day' => false,
                    'description' => '',
                    'location' => '',
                ];
            }

            public function createEvent(string $calendarId, array $data): ?array
            {
                $this->created = $data;

                return ['id' => 'e2', 'calendar_id' => $calendarId] + $data;
            }

            public function updateEvent(string $calendarId, string $eventId, array $data): ?array
            {
                return ['id' => $eventId, 'calendar_id' => $calendarId] + $data;
            }

            public function deleteEvent(string $calendarId, string $eventId): bool
            {
                return $calendarId === 'cal1';
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function eventData(): array
    {
        return [
            'title' => '<b>Clean</b>',
            'start' => '2027-01-01T10:00:00+00:00',
            'end' => '2027-01-01T11:00:00+00:00',
            'all_day' => false,
            'description' => '',
            'location' => '',
        ];
    }
}
