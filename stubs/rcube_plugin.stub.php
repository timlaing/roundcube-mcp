<?php

/**
 * Minimal scaffold stub for PHPStan only (roadmap R00).
 *
 * Roundcube core is not a Composer dependency of a plugin, so static analysis
 * needs symbol declarations. R03 replaces this with version-compatible
 * Roundcube 1.6/1.7 stubs covering the APIs actually used.
 */
class rcube_plugin
{
    public function init(): void
    {
    }

    public function load_config(string $fname = 'config.inc.php'): bool
    {
    }
}
