<?php

declare(strict_types=1);

namespace RoundcubeMcp\Calendar;

/**
 * Narrow calendar boundary for the authenticated user's native Calendar plugin
 * driver. No direct database access, no user identifiers in arguments or
 * returned records.
 */
interface CalendarBackend
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listCalendars(): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listEvents(
        string $calendarId,
        int $limit,
        int $offset,
        ?string $start = null,
        ?string $end = null
    ): array;

    /**
     * @return list<array<string, mixed>>
     */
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
    ): array;

    /**
     * @return array<string, mixed>|null
     */
    public function getEvent(string $calendarId, string $eventId): ?array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function createEvent(string $calendarId, array $data): ?array;

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function updateEvent(string $calendarId, string $eventId, array $data): ?array;

    public function deleteEvent(string $calendarId, string $eventId): bool;
}
