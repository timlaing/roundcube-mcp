<?php

/**
 * Minimal native Roundcube Calendar plugin stubs for PHPStan (issue #79).
 *
 * Mirrors the upstream Kolab calendar_driver interface surface used by the
 * fail-closed native adapter. Never loaded at runtime by this plugin.
 */

abstract class calendar_driver // NOSONAR - upstream API
{
    /** @return mixed */
    public function list_calendars($filter = 0, &$tree = null) // NOSONAR - upstream API
    {
    }

    /** @return mixed */
    public function load_events($start, $end, $query = null, $calendars = null, $virtual = true, $modifiedsince = null) // NOSONAR - upstream API
    {
    }

    /** @return mixed */
    public function get_event($event, $scope = 0, $full = false) // NOSONAR - upstream API
    {
    }

    public function new_event($event) // NOSONAR - upstream API
    {
    }

    public function edit_event($event) // NOSONAR - upstream API
    {
    }

    public function remove_event($event, $force = true) // NOSONAR - upstream API
    {
    }
}

class calendar extends rcube_plugin // NOSONAR - upstream API
{
    public mixed $driver;
}
