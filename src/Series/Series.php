<?php

declare(strict_types=1);

namespace App\Series;

/**
 * An episode the show makes again and again, as configured in the "app.series" parameter:
 * its draft is prepared on schedule, and waits for the editor like any other.
 */
final readonly class Series
{
    /**
     * @param string       $schedule when to prepare a draft, as a cron expression
     * @param string|null  $timezone of the schedule, the one of PHP by default
     * @param string|null  $feed     RSS or Atom: each draft is about what is new in it, and there is none without news
     * @param bool         $search   whether the hosts search the web for (more) sources
     * @param list<string> $hosts    ids of the two hosts, none for the show's usual duo
     */
    public function __construct(
        public string $name,
        public string $topic,
        public string $schedule,
        public ?string $timezone = null,
        public ?string $feed = null,
        public bool $search = true,
        public int $minutes = 2,
        public ?string $tone = null,
        public array $hosts = [],
    ) {
    }
}
