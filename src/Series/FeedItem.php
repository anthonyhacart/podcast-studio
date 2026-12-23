<?php

declare(strict_types=1);

namespace App\Series;

use DateTimeImmutable;

/**
 * An entry of a feed.
 */
final readonly class FeedItem
{
    /**
     * @param string $summary plain text, often only the beginning of the page
     */
    public function __construct(
        public string $title,
        public string $url,
        public string $summary = '',
        public ?DateTimeImmutable $publishedAt = null,
    ) {
    }
}
