<?php

/**
 * Minimal scaffold stub for PHPStan only (roadmap R03).
 *
 * Declares the Roundcube plugin base surface used by the plugin. Names mirror
 * the upstream Roundcube API, so Sonar's naming rules are suppressed here.
 * R03 expands version-compatible stubs for 1.6/1.7 as needed.
 */
class rcube_plugin // NOSONAR - upstream Roundcube class name
{
    public function init(): void
    {
    }

    public function load_config(string $fname = 'config.inc.php'): bool // NOSONAR - upstream API
    {
    }
}
