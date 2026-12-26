<?php

/**
 * Minimal Roundcube rcmail stub for PHPStan (roadmap R06).
 */
class rcmail // NOSONAR - upstream Roundcube class name
{
    public mixed $user = null;
    public mixed $config = null;
    public mixed $output = null;

    public static function get_instance(string $action = '', ?array $args = null): self // NOSONAR - upstream API
    {
    }

    public function request_token(): string // NOSONAR - upstream API
    {
    }
}
