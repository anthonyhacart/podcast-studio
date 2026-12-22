<?php

declare(strict_types=1);

namespace App\Episode;

use DateTimeImmutable;

/**
 * An episode written but not recorded yet, as the studio lists it.
 */
final readonly class Draft
{
    public function __construct(
        public string $id,
        public string $title,
        public string $topic,
        public DateTimeImmutable $createdAt,
    ) {
    }
}
