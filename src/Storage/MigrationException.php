<?php

declare(strict_types=1);

namespace RoundcubeMcp\Storage;

use RuntimeException;

/**
 * Raised when a plugin schema migration cannot be applied.
 */
final class MigrationException extends RuntimeException
{
}
