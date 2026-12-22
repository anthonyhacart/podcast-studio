<?php

declare(strict_types=1);

namespace App\Series;

use DateTimeImmutable;

/**
 * Where a series is: its last draft, and what was in its feed by then.
 */
final readonly class Progress
{
    /**
     * @param list<string> $seen the links of the feed
     */
    public function __construct(
        public string $episode,
        public DateTimeImmutable $draftedAt,
        public array $seen = [],
    ) {
    }
}
