<?php

declare(strict_types=1);

namespace App\Episode;

/**
 * An answer to a listener, voiced. It is given to them and not kept.
 */
final readonly class Reply
{
    /**
     * @param list<Line> $lines
     * @param string     $mp3   the lines, one after the other
     */
    public function __construct(
        public array $lines,
        public string $mp3,
    ) {
    }
}
