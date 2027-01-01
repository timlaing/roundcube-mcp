<?php

declare(strict_types=1);

namespace RoundcubeMcp\Calendar;

use DateTimeImmutable;
use RoundcubeMcp\Auth\GrantPolicy;
use RoundcubeMcp\Config;

/**
 * Policy boundary for native Calendar plugin access (issue #79).
 *
 * Enforces admin enablement, explicit scopes, hidden calendar exclusions and
 * bounded pagination/inputs before any backend call. Only opaque calendar and
 * event identifiers are accepted; user identities always come from the
 * authenticated grant context.
 */
final class CalendarService
{
    private const MAX_SPAN_SECONDS = 366 * 86400;
    private const VIRTUAL_BIRTHDAYS = '__bdays__';
    private const TEXT_FIELDS = ['title' => 255, 'location' => 255, 'description' => 4000];

    public function __construct(
        private readonly CalendarBackend $backend,
        private readonly GrantPolicy $policy,
        private readonly Config $config,
    ) {
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function listCalendars(array $scopes, array $hidden): array
    {
        if (!$this->readAllowed($scopes)) {
            return [];
        }

        $out = [];
        foreach ($this->backend->listCalendars() as $calendar) {
            $id = (string) ($calendar['id'] ?? '');
            if ($this->calendarAllowed($id, $hidden)) {
                $out[] = $calendar;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function listEvents(
        string $calendarId,
        array $scopes,
        array $hidden,
        int $limit = 25,
        int $offset = 0,
        ?string $start = null,
        ?string $end = null
    ): array {
        if (!$this->readAllowed($scopes) || !$this->calendarAllowed($calendarId, $hidden)) {
            return [];
        }
        $range = $this->validRange($start, $end);

        return $range === null ? [] : $this->backend->listEvents(
            $calendarId,
            max(1, min(100, $limit)),
            max(0, $offset),
            $range[0],
            $range[1]
        );
    }

    /**
     * @param string|array<int, string>|null $calendarId
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @param array{start?: ?string, end?: ?string} $range
     * @return list<array<string, mixed>>
     */
    public function searchEvents(
        string $query,
        string|array|null $calendarId,
        array $scopes,
        array $hidden,
        int $limit = 25,
        int $offset = 0,
        array $range = []
    ): array {
        $cleanQuery = trim($query);
        if (!$this->readAllowed($scopes) || $cleanQuery === '') {
            return [];
        }

        $permitted = $this->permittedCalendars($calendarId, $hidden);
        $bounds = $this->validRange($range['start'] ?? null, $range['end'] ?? null);
        if ($permitted === [] || $bounds === null) {
            return [];
        }

        return $this->backend->searchEvents(
            mb_substr($cleanQuery, 0, 200),
            count($permitted) === 1 ? $permitted[0] : $permitted,
            max(1, min(100, $limit)),
            max(0, $offset),
            $bounds[0],
            $bounds[1]
        );
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return array<string, mixed>|null
     */
    public function getEvent(string $calendarId, string $eventId, array $scopes, array $hidden): ?array
    {
        if (
            !$this->readAllowed($scopes)
            || !$this->calendarAllowed($calendarId, $hidden)
            || !$this->idValid($eventId)
        ) {
            return null;
        }

        return $this->backend->getEvent($calendarId, $eventId);
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function createEvent(string $calendarId, array $data, array $scopes, array $hidden): ?array
    {
        if (!$this->writeAllowed($scopes) || !$this->calendarAllowed($calendarId, $hidden)) {
            return null;
        }
        $clean = $this->cleanEventData($data, true);

        return $clean === null ? null : $this->backend->createEvent($calendarId, $clean);
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function updateEvent(
        string $calendarId,
        string $eventId,
        array $data,
        array $scopes,
        array $hidden
    ): ?array {
        if (
            !$this->writeAllowed($scopes)
            || !$this->calendarAllowed($calendarId, $hidden)
            || !$this->idValid($eventId)
        ) {
            return null;
        }
        $clean = $this->cleanEventData($data, false);
        $current = $clean === null ? null : $this->backend->getEvent($calendarId, $eventId);
        if ($current !== null && (string) ($current['calendar_id'] ?? $calendarId) !== $calendarId) {
            $current = null;
        }
        if ($current !== null) {
            $start = isset($clean['start']) && is_string($clean['start'])
                ? $clean['start']
                : (string) $current['start'];
            $end = isset($clean['end']) && is_string($clean['end']) ? $clean['end'] : (string) $current['end'];
            if (!$this->spanValid($start, $end)) {
                $current = null;
            }
        }

        return $current === null ? null : $this->backend->updateEvent($calendarId, $eventId, $clean);
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     */
    public function deleteEvent(string $calendarId, string $eventId, array $scopes, array $hidden): bool
    {
        if (
            !$this->writeAllowed($scopes)
            || !$this->calendarAllowed($calendarId, $hidden)
            || !$this->idValid($eventId)
        ) {
            return false;
        }

        return $this->backend->deleteEvent($calendarId, $eventId);
    }

    /**
     * @param list<string> $hidden
     */
    public function calendarAllowed(string $calendarId, array $hidden): bool
    {
        if (
            !$this->idValid($calendarId)
            || $calendarId === self::VIRTUAL_BIRTHDAYS
            || in_array($calendarId, $hidden, true)
            || in_array($calendarId, $this->config->hiddenCalendars(), true)
        ) {
            return false;
        }
        foreach ($this->backend->listCalendars() as $calendar) {
            if ((string) ($calendar['id'] ?? '') === $calendarId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string|array<int, string>|null $calendarId
     * @param list<string> $hidden
     * @return list<string>
     */
    private function permittedCalendars(string|array|null $calendarId, array $hidden): array
    {
        return GrantPolicy::permittedResources(
            $calendarId,
            fn (string $id): bool => $this->calendarAllowed($id, $hidden),
            fn (): array => array_map(
                static fn (array $calendar): string => (string) ($calendar['id'] ?? ''),
                $this->backend->listCalendars()
            )
        );
    }

    /**
     * @param list<string> $scopes
     */
    private function readAllowed(array $scopes): bool
    {
        return $this->config->allowCalendar()
            && $this->policy->scopesGranted($scopes, ['calendar.read']);
    }

    /**
     * @param list<string> $scopes
     */
    private function writeAllowed(array $scopes): bool
    {
        return $this->config->allowCalendar()
            && !$this->config->readOnly()
            && $this->policy->scopesGranted($scopes, ['calendar.write']);
    }

    private function idValid(string $id): bool
    {
        return $id !== ''
            && strlen($id) <= 255
            && preg_match('/[\x00-\x1F\x7F]/', $id) !== 1;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private function cleanEventData(array $data, bool $create): ?array
    {
        $clean = $this->cleanTextFields($data, $create);
        $dates = $this->cleanDates($data);
        if ($dates === null) {
            return null;
        }
        $clean = array_merge($clean, $dates);

        if (isset($data['all_day'])) {
            if (!is_bool($data['all_day'])) {
                return null;
            }
            $clean['all_day'] = $data['all_day'];
        }

        return $this->validEventData($clean, $create) ? $clean : null;
    }

    /**
     * @param array<string, mixed> $clean
     */
    private function validEventData(array $clean, bool $create): bool
    {
        if ($create) {
            return ($clean['title'] ?? '') !== ''
                && isset($clean['start'], $clean['end'])
                && $this->spanValid($clean['start'], $clean['end']);
        }

        return $clean !== [];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function cleanTextFields(array $data, bool $create): array
    {
        $clean = [];
        foreach (self::TEXT_FIELDS as $field => $max) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $clean[$field] = mb_substr(trim(strip_tags($data[$field])), 0, $max);
            } elseif ($create) {
                $clean[$field] = '';
            }
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>|null
     */
    private function cleanDates(array $data): ?array
    {
        $clean = [];
        foreach (['start', 'end'] as $field) {
            if (!isset($data[$field])) {
                continue;
            }
            if (!is_string($data[$field]) || $this->parseDate($data[$field]) === null) {
                return null;
            }
            $clean[$field] = $data[$field];
        }

        return $clean;
    }

    private function spanValid(string $start, string $end): bool
    {
        $from = $this->parseDate($start);
        $to = $this->parseDate($end);

        return $from !== null
            && $to !== null
            && $to >= $from
            && $to->getTimestamp() - $from->getTimestamp() <= self::MAX_SPAN_SECONDS;
    }

    /**
     * @return array{?string, ?string}|null
     */
    private function validRange(?string $start, ?string $end): ?array
    {
        $from = $start !== null ? $this->parseDate($start) : new DateTimeImmutable('now');
        $to = null;
        if ($end !== null) {
            $to = $this->parseDate($end);
        } elseif ($from !== null) {
            $to = $from->modify('+30 days');
        }
        if ($from === null || $to === null || !$this->spanValid($from->format(DATE_ATOM), $to->format(DATE_ATOM))) {
            return null;
        }

        return [$from->format(DATE_ATOM), $to->format(DATE_ATOM)];
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        if (
            strlen($value) < 10
            || strlen($value) > 32
            || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1
            || (strlen($value) > 10 && $value[10] !== 'T')
        ) {
            return null;
        }
        try {
            $date = new DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        return $date->format('Y-m-d') === substr($value, 0, 10) ? $date : null;
    }
}
