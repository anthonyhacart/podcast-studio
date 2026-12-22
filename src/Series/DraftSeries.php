<?php

declare(strict_types=1);

namespace App\Series;

/**
 * The message of the schedule: it is time to prepare a draft of this series.
 */
final readonly class DraftSeries
{
    public function __construct(
        public string $name,
    ) {
    }
}
