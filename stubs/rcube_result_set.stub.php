<?php

declare(strict_types=1);

// NOSONAR - upstream API
class rcube_result_set
{
    /** @var list<array<string, mixed>> */
    public array $records = [];

    public int $count = 0;

    public function next(): mixed
    {
        return null;
    }
}
