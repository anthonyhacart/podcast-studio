<?php

declare(strict_types=1);

namespace App\Episode;

use RuntimeException;

/**
 * The line is no longer the one the editor read: the script was changed in the meantime.
 */
final class StaleLineException extends RuntimeException
{
    public function __construct(int $number, string $text)
    {
        parent::__construct(\sprintf('Line %d is not the one you read, the script has changed. It now says: "%s"', $number, $text));
    }
}
