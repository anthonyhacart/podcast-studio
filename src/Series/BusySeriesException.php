<?php

declare(strict_types=1);

namespace App\Series;

use RuntimeException;

/**
 * A draft of the series is being prepared right now: a second one would be the same.
 */
final class BusySeriesException extends RuntimeException
{
    public function __construct(Series $series)
    {
        parent::__construct(\sprintf('A draft of the series "%s" is already being prepared.', $series->name));
    }
}
