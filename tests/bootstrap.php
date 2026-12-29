<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap.
 *
 * Roundcube core is not available in unit tests. Integration tests get a real
 * Roundcube from the synthetic environment once roadmap R02 lands.
 */

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (is_file($autoload)) {
    require $autoload;
}

require_once __DIR__ . '/Support/FakeRoundcube.php';
