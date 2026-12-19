<?php

declare(strict_types=1);

namespace RoundcubeMcp\Settings;

use RuntimeException;

/**
 * Native Roundcube settings page: consent, connected apps, revocation.
 *
 * Scaffold placeholder for roadmap R06.
 */
final class SettingsController
{
    /**
     * @throws RuntimeException Always, until R06 implements settings.
     */
    public function render(): never
    {
        throw new RuntimeException('Not implemented: settings UI arrives in roadmap R06.');
    }
}
