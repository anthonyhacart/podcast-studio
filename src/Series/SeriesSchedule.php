<?php

declare(strict_types=1);

namespace App\Series;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * When the worker (`make worker`) prepares the drafts of the series. A date missed while it
 * was off is made up for when it starts again, once however many were missed.
 */
#[AsSchedule('series')]
final class SeriesSchedule implements ScheduleProviderInterface
{
    /** Not "series-…", which is the lock of the series of that name. */
    private const LOCK = 'schedule-of-series';

    private ?Schedule $schedule = null;

    public function __construct(
        private readonly SeriesList $series,
        private readonly CacheInterface $cache,
        private readonly LockFactory $locks,
    ) {
    }

    public function getSchedule(): Schedule
    {
        if (null !== $this->schedule) {
            return $this->schedule;
        }

        // two workers do not both prepare the draft
        $schedule = (new Schedule())->stateful($this->cache)->processOnlyLastMissedRun(true)->lock($this->locks->createLock(self::LOCK));
        foreach ($this->series->all as $series) {
            $schedule->add(RecurringMessage::cron($series->schedule, new DraftSeries($series->name), $series->timezone));
        }

        return $this->schedule = $schedule;
    }
}
