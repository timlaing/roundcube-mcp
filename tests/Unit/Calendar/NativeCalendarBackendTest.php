<?php

declare(strict_types=1);

namespace {
    // Minimal native Roundcube Calendar plugin doubles for unit tests only.
    if (!class_exists('calendar_driver')) {
        abstract class calendar_driver // NOSONAR - test double for native API
        {
            /** @return array<int|string, array<string, mixed>> */
            public function list_calendars($filter = 0, &$tree = null)
            {
                return [];
            }

            /** @return list<array<string, mixed>> */
            public function load_events($start, $end, $query = null, $calendars = null, $virtual = true, $modifiedsince = null)
            {
                return [];
            }

            /** @return array<string, mixed>|null */
            public function get_event($event, $scope = 0, $full = false)
            {
                return null;
            }

            public function new_event($event)
            {
                return false;
            }

            public function edit_event($event)
            {
                return false;
            }

            public function remove_event($event, $force = true)
            {
                return false;
            }
        }
    }

    if (!class_exists('calendar')) {
        class calendar // NOSONAR - test double for native API
        {
            public ?calendar_driver $lazyDriver = null;

            public function __get(string $name): mixed
            {
                return $name === 'driver' ? $this->lazyDriver : null;
            }
        }
    }
}

namespace RoundcubeMcp\Tests\Unit\Calendar {
    use PHPUnit\Framework\TestCase;
    use RoundcubeMcp\Calendar\NativeCalendarBackend;
    use RoundcubeMcp\Exception\PluginException;

    final class NativeCalendarBackendTest extends TestCase
    {
        protected function setUp(): void
        {
            \rcmail::get_instance()->plugins = null;
        }

        public function testFailsClosedWhenPluginIsUnavailable(): void
        {
            $backend = new NativeCalendarBackend();

            $this->expectException(PluginException::class);
            $backend->listCalendars();
        }

        public function testLazyDriverCreationUpdateAndNormalization(): void
        {
            $driver = new class extends \calendar_driver {
                /** @var array<string, mixed>|null */
                public ?array $created = null;
                /** @var array<string, mixed>|null */
                public ?array $updated = null;
                public bool $virtual = false;
                public bool $recurring = false;

                /** @return array<int|string, array<string, mixed>> */
                public function list_calendars($filter = 0, &$tree = null)
                {
                    return [
                        'cal1' => ['id' => 'cal1', 'name' => '<b>Personal</b>', 'editable' => true],
                        'shared' => ['id' => 'shared', 'name' => 'Shared', 'group' => 'other user'],
                        '__bdays__' => ['id' => '__bdays__', 'name' => 'Birthdays'],
                    ];
                }

                /** @return list<array<string, mixed>> */
                public function load_events($start, $end, $query = null, $calendars = null, $virtual = true, $modifiedsince = null)
                {
                    $this->virtual = (bool) $virtual;

                    return [[
                        'id' => 'e1',
                        'calendar' => 'cal1',
                        'title' => '<i>Meeting</i>',
                        'start' => new \DateTime('2026-01-01T10:00:00+00:00'),
                        'end' => new \DateTime('2026-01-01T11:00:00+00:00'),
                        'allday' => false,
                        'description' => str_repeat('D', 5000) . ' Needle',
                        'location' => 'Room',
                    ]];
                }

                /** @return array<string, mixed>|null */
                public function get_event($event, $scope = 0, $full = false)
                {
                    return [
                        'id' => $event['id'] ?? 'e1',
                        'calendar' => 'cal1',
                        'uid' => 'existing-uid',
                        'title' => 'Original',
                        'start' => new \DateTime('2026-01-01T10:00:00+00:00'),
                        'end' => new \DateTime('2026-01-01T11:00:00+00:00'),
                        'allday' => false,
                        'description' => str_repeat('D', 5000),
                        'location' => 'Room',
                        'attendees' => [['email' => 'bob@example.test']],
                        'valarms' => [['trigger' => '-PT15M']],
                        'recurrence' => $this->recurring ? ['FREQ' => 'WEEKLY'] : null,
                    ];
                }

                public function new_event($event)
                {
                    $this->created = $event;

                    return 'e2';
                }

                public function edit_event($event)
                {
                    $this->updated = $event;

                    return true;
                }

                public function remove_event($event, $force = true)
                {
                    return $event['id'] === 'e1';
                }
            };
            $calendar = new \calendar();
            $calendar->lazyDriver = $driver;
            \rcmail::get_instance()->plugins = new class ($calendar) {
                public function __construct(private \calendar $calendar)
                {
                }

                public function get_plugin(string $name): ?\calendar
                {
                    return $name === 'calendar' ? $this->calendar : null;
                }
            };

            $backend = new NativeCalendarBackend();
            self::assertSame('Personal', $backend->listCalendars()[0]['name']);
            self::assertCount(1, $backend->listCalendars());
            self::assertSame('Meeting', $backend->listEvents('cal1', 25, 0)[0]['title']);
            self::assertTrue($driver->virtual);
            self::assertSame(4000, strlen($backend->searchEvents('Meeting', 'cal1', 25, 0)[0]['description']));
            self::assertCount(1, $backend->searchEvents('Needle', 'cal1', 25, 0));

            self::assertNotNull($backend->createEvent('cal1', [
                'title' => 'New',
                'start' => '2026-01-01T10:00:00+00:00',
                'end' => '2026-01-01T11:00:00+00:00',
                'all_day' => false,
                'description' => '',
                'location' => '',
            ]));
            self::assertNotEmpty($driver->created['uid']);
            self::assertInstanceOf(\DateTime::class, $driver->created['start']);

            self::assertNotNull($backend->updateEvent('cal1', 'e1', ['title' => 'Renamed']));
            self::assertSame('existing-uid', $driver->updated['uid']);
            self::assertSame(5000, strlen((string) $driver->updated['description']));
            self::assertSame([['email' => 'bob@example.test']], $driver->updated['attendees']);
            self::assertSame([['trigger' => '-PT15M']], $driver->updated['valarms']);

            $driver->recurring = true;
            self::assertFalse($backend->deleteEvent('cal1', 'e1'));
            $driver->recurring = false;
            self::assertTrue($backend->deleteEvent('cal1', 'e1'));
            self::assertFalse($backend->deleteEvent('cal1', 'missing'));
        }
    }
}
