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
            if (!$this->calendarAllowed($id, $hidden)) {
                continue;
            }
            $out[] = $calendar;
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
        if ($range === null) {
            return [];
        }

        return $this->backend->listEvents(
            $calendarId,
            $this->boundLimit($limit),
            max(0, $offset),
            $range[0],
            $range[1]
        );
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $hidden
     * @return list<array<string, mixed>>
     */
    public function searchEvents(
        string $query,
        ?string $calendarId,
        array $scopes,
        array $hidden,
        int $limit = 25,
        int $offset = 0,
        ?string $start = null,
        ?string $end = null
    ): array {
        $cleanQuery = trim($query);
        if (
            !$this->readAllowed($scopes)
            || $cleanQuery === ''
            || ($calendarId !== null && !$this->calendarAllowed($calendarId, $hidden))
        ) {
            return [];
        }
        $range = $this->validRange($start, $end);
        if ($range === null) {
            return [];
        }

        return $this->backend->searchEvents(
            mb_substr($cleanQuery, 0, 200),
            $calendarId,
            $this->boundLimit($limit),
            max(0, $offset),
            $range[0],
            $range[1]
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
        if ($clean === null) {
            return null;
        }

        return $this->backend->createEvent($calendarId, $clean);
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
        if ($clean === null) {
            return null;
        }

        return $this->backend->updateEvent($calendarId, $eventId, $clean);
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
        return $this->idValid($calendarId)
            && $calendarId !== self::VIRTUAL_BIRTHDAYS
            && !in_array($calendarId, $hidden, true)
            && !in_array($calendarId, $this->config->hiddenCalendars(), true);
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

    private function boundLimit(int $limit): int
    {
        return max(1, min(100, $limit));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private function cleanEventData(array $data, bool $create): ?array
    {
        $clean = [];
        foreach (['title' => 255, 'location' => 255, 'description' => 4000] as $field => $max) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $clean[$field] = mb_substr(trim(strip_tags($data[$field])), 0, $max);
            } elseif ($create) {
                $clean[$field] = '';
            }
        }

        if (isset($data['all_day'])) {
            if (!is_bool($data['all_day'])) {
                return null;
            }
            $clean['all_day'] = $data['all_day'];
        }

        foreach (['start', 'end'] as $field) {
            if (isset($data[$field])) {
                if (!is_string($data[$field]) || $this->parseDate($data[$field]) === null) {
                    return null;
                }
                $clean[$field] = $data[$field];
            }
        }

        if ($create) {
            if (
                ($clean['title'] ?? '') === ''
                || !isset($clean['start'], $clean['end'])
            ) {
                return null;
            }
        } elseif ($clean === []) {
            return null;
        }

        if (isset($clean['start'], $clean['end'])) {
            $start = $this->parseDate($clean['start']);
            $end = $this->parseDate($clean['end']);
            if (
                $start === null
                || $end === null
                || $end < $start
                || $end->getTimestamp() - $start->getTimestamp() > self::MAX_SPAN_SECONDS
            ) {
                return null;
            }
        }

        return $clean;
    }

    /**
     * @return array{?string, ?string}|null
     */
    private function validRange(?string $start, ?string $end): ?array
    {
        $from = null;
        $to = null;
        if ($start !== null) {
            $from = $this->parseDate($start);
            if ($from === null) {
                return null;
            }
        }
        if ($end !== null) {
            $to = $this->parseDate($end);
            if ($to === null) {
                return null;
            }
        }
        if (
            $from !== null
            && $to !== null
            && ($to < $from || $to->getTimestamp() - $from->getTimestamp() > self::MAX_SPAN_SECONDS)
        ) {
            return null;
        }

        return [$start, $end];
    }

    private function parseDate(string $value): ?DateTimeImmutable
    {
        if (
            strlen($value) > 32
            || preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})?)?$/', $value) !== 1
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
