<?php

declare(strict_types=1);

namespace RoundcubeMcp\Calendar;

use DateTimeImmutable;
use DateTimeInterface;
use RoundcubeMcp\Exception\PluginException;

/**
 * Fail-closed adapter for the authenticated user's native Roundcube Calendar
 * plugin driver (issue #79).
 *
 * Uses only the upstream calendar_driver surface. When the Calendar plugin or
 * its driver is not loaded, every operation fails closed with PluginException;
 * no direct database or CalDAV access is attempted.
 */
final class NativeCalendarBackend implements CalendarBackend
{
    private const BIRTHDAY_CALENDAR_ID = '__bdays__';

    public function listCalendars(): array
    {
        $raw = $this->driver()->list_calendars();
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $key => $row) {
            if (!is_array($row)) {
                continue;
            }
            $calendar = $this->normalizeCalendar($row, (string) $key);
            if ($calendar !== null) {
                $out[] = $calendar;
            }
        }

        return $out;
    }

    public function listEvents(
        string $calendarId,
        int $limit,
        int $offset,
        ?string $start = null,
        ?string $end = null
    ): array {
        $driver = $this->driver();
        $range = $this->range($start, $end);
        $raw = $driver->load_events($range[0], $range[1], null, [$calendarId], true);

        return $this->collect($raw, $calendarId, null, $limit, $offset);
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
        $driver = $this->driver();
        $range = $this->range($start, $end);
        if (is_array($calendarId)) {
            $calendars = $calendarId;
        } elseif (is_string($calendarId)) {
            $calendars = [$calendarId];
        } else {
            $calendars = null;
        }
        $raw = $driver->load_events($range[0], $range[1], $query, $calendars, true);

        return $this->collect($raw, is_string($calendarId) ? $calendarId : null, $query, $limit, $offset);
    }

    public function getEvent(string $calendarId, string $eventId): ?array
    {
        $raw = $this->driver()->get_event(['id' => $eventId, 'calendar' => $calendarId]);
        if (!is_array($raw)) {
            return null;
        }

        $event = $this->normalizeEvent($raw);
        if ($event === null || $event['calendar_id'] !== $calendarId || $event['id'] !== $eventId) {
            return null;
        }

        return $event;
    }

    public function createEvent(string $calendarId, array $data): ?array
    {
        $driver = $this->driver();
        $native = [
            'calendar' => $calendarId,
            'title' => (string) ($data['title'] ?? ''),
            'start' => new \DateTime((string) ($data['start'] ?? '')),
            'end' => new \DateTime((string) ($data['end'] ?? '')),
            'allday' => (bool) ($data['all_day'] ?? false),
        ];
        foreach (['description', 'location'] as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && $data[$field] !== '') {
                $native[$field] = $data[$field];
            }
        }

        $native['uid'] = bin2hex(random_bytes(8)) . '@roundcube-mcp';

        $id = $driver->new_event($native);
        if ($id === false || $id === null || $id === '') {
            return null;
        }

        return $this->getEvent($calendarId, (string) $id);
    }

    public function updateEvent(string $calendarId, string $eventId, array $data): ?array
    {
        $driver = $this->driver();
        $current = $driver->get_event(['id' => $eventId, 'calendar' => $calendarId]);
        $native = is_array($current) ? $this->nativeUpdate($current, $calendarId, $eventId, $data) : null;
        if ($native === null) {
            return null;
        }

        return $driver->edit_event($native) === false ? null : $this->getEvent($calendarId, $eventId);
    }

    /**
     * @param array<string, mixed> $current
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private function nativeUpdate(array $current, string $calendarId, string $eventId, array $data): ?array
    {
        $existing = $this->normalizeEvent($current);
        if ($existing === null || $existing['calendar_id'] !== $calendarId || $existing['id'] !== $eventId) {
            return null;
        }

        return [
            'id' => $eventId,
            'calendar' => $calendarId,
            'uid' => isset($current['uid']) && is_string($current['uid']) && $current['uid'] !== ''
                ? $current['uid']
                : bin2hex(random_bytes(8)) . '@roundcube-mcp',
            'title' => isset($data['title']) && is_string($data['title'])
                ? (string) $data['title']
                : (string) ($current['title'] ?? ''),
            'start' => new \DateTime($this->nativeDate($data['start'] ?? null, $current['start'] ?? null)),
            'end' => new \DateTime($this->nativeDate($data['end'] ?? null, $current['end'] ?? null)),
            'allday' => isset($data['all_day'])
                ? (bool) $data['all_day']
                : (bool) ($current['allday'] ?? false),
            'description' => isset($data['description']) && is_string($data['description'])
                ? (string) $data['description']
                : (string) ($current['description'] ?? ''),
            'location' => isset($data['location']) && is_string($data['location'])
                ? (string) $data['location']
                : (string) ($current['location'] ?? ''),
        ];
    }

    private function nativeDate(mixed $override, mixed $current): string
    {
        if (is_string($override) && $override !== '') {
            return $override;
        }

        return $current instanceof \DateTimeInterface ? $current->format(DATE_ATOM) : (string) $current;
    }

    public function deleteEvent(string $calendarId, string $eventId): bool
    {
        $driver = $this->driver();
        if ($this->getEvent($calendarId, $eventId) === null) {
            return false;
        }

        return $driver->remove_event(['id' => $eventId, 'calendar' => $calendarId], true) !== false;
    }

    private function driver(): \calendar_driver
    {
        $rcmail = \rcmail::get_instance();
        $plugins = $rcmail->plugins ?? null;
        if (!is_object($plugins) || !method_exists($plugins, 'get_plugin')) {
            throw new PluginException('Native Calendar plugin is unavailable.');
        }

        $calendar = $plugins->get_plugin('calendar');
        if (!$calendar instanceof \calendar) {
            throw new PluginException('Native Calendar plugin is unavailable.');
        }

        $driver = $calendar->driver;
        if (!$driver instanceof \calendar_driver) {
            throw new PluginException('Native Calendar plugin driver is unavailable.');
        }

        foreach (['list_calendars', 'load_events', 'get_event', 'new_event', 'edit_event', 'remove_event'] as $method) {
            if (!method_exists($driver, $method)) {
                throw new PluginException('Native Calendar plugin driver is incomplete.');
            }
        }

        return $driver;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function normalizeCalendar(array $row, string $fallbackId): ?array
    {
        $id = (string) ($row['id'] ?? $fallbackId);
        if ($id === '' || $id === self::BIRTHDAY_CALENDAR_ID) {
            return null;
        }

        $group = isset($row['group']) && is_string($row['group']) ? strtolower(trim($row['group'])) : '';
        if ($group !== '' && !in_array($group, ['personal', 'default'], true)) {
            return null;
        }

        $name = isset($row['name']) && is_string($row['name']) ? trim(strip_tags($row['name'])) : '';
        $readonly = isset($row['readonly']) ? (bool) $row['readonly'] : !($row['editable'] ?? true);

        return [
            'id' => mb_substr($id, 0, 255),
            'name' => mb_substr($name, 0, 255),
            'readonly' => $readonly,
        ];
    }

    /**
     * @param mixed $raw
     * @return list<array<string, mixed>>
     */
    private function collect(mixed $raw, ?string $calendarId, ?string $query, int $limit, int $offset): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $events = [];
        foreach ($raw as $row) {
            if (!is_array($row)) {
                continue;
            }
            $event = $this->normalizeEvent($row);
            if ($event === null) {
                continue;
            }
            if ($calendarId !== null && $event['calendar_id'] !== $calendarId) {
                continue;
            }
            if ($query !== null && !$this->matchesQuery($event, $query)) {
                continue;
            }
            $events[] = $event;
        }

        return array_slice($events, $offset, $limit);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function normalizeEvent(array $row): ?array
    {
        $id = (string) ($row['id'] ?? '');
        $calendarId = (string) ($row['calendar'] ?? '');
        if ($id === '' || $calendarId === '' || $calendarId === self::BIRTHDAY_CALENDAR_ID) {
            return null;
        }

        $allDay = (bool) ($row['allday'] ?? false);

        return [
            'id' => mb_substr($id, 0, 255),
            'calendar_id' => mb_substr($calendarId, 0, 255),
            'title' => $this->text($row['title'] ?? '', 255),
            'start' => $this->date($row['start'] ?? null, $allDay),
            'end' => $this->date($row['end'] ?? null, $allDay),
            'all_day' => $allDay,
            'location' => $this->text($row['location'] ?? '', 255),
            'description' => $this->text($row['description'] ?? '', 4000),
        ];
    }

    /**
     * @param array<string, mixed> $event
     */
    private function matchesQuery(array $event, string $query): bool
    {
        $needle = mb_strtolower(trim($query));

        return $needle !== '' && (
            str_contains(mb_strtolower((string) $event['title']), $needle)
            || str_contains(mb_strtolower((string) $event['description']), $needle)
            || str_contains(mb_strtolower((string) $event['location']), $needle)
        );
    }

    private function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim(strip_tags($value)), 0, $max) : '';
    }

    private function date(mixed $value, bool $allDay): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format($allDay ? 'Y-m-d' : DATE_ATOM);
        }

        return is_string($value) ? mb_substr(trim($value), 0, 32) : '';
    }

    /**
     * Bounded time range (at most 366 days) as Unix timestamps.
     *
     * @return array{int, int}
     */
    private function range(?string $start, ?string $end): array
    {
        $from = $start !== null ? new DateTimeImmutable($start) : new DateTimeImmutable('now');
        $to = $end !== null ? new DateTimeImmutable($end) : $from->modify('+30 days');

        return [$from->getTimestamp(), $to->getTimestamp()];
    }
}
