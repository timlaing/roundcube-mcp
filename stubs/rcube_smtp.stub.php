<?php

/**
 * Minimal native Roundcube SMTP stub for PHPStan (roadmap R09).
 */
class rcube_smtp // NOSONAR - upstream API
{
    public function send_mail(string $from, array $to, array $headers = [], string $body = ''): bool // NOSONAR - upstream API
    {
    }

    public function disconnect(): void // NOSONAR - upstream API
    {
    }
}
