<?php

/**
 * Minimal scaffold stub for PHPStan only (roadmap R03).
 *
 * Declares the Roundcube utility surface used by the plugin. Names mirror the
 * upstream Roundcube API, so Sonar's naming rules are suppressed here.
 */
class rcmail_utils // NOSONAR - upstream Roundcube class name
{
    public static function db(): rcube_db
    {
    }
}
