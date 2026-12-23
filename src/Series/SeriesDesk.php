<?php

declare(strict_types=1);

namespace App\Series;

use App\Episode\Brief;
use App\Episode\InvalidScriptException;
use App\Episode\NothingFoundException;
use App\Episode\Researcher;
use App\Episode\Source;
use App\Episode\SourceReader;
use App\Episode\Studio;
use App\Episode\UnreadableSourceException;
use InvalidArgumentException;
use Symfony\AI\Agent\Exception\ExceptionInterface as AgentException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

use function Symfony\Component\String\u;

/**
 * Prepares the drafts of the series, in place of an editor: gathers the sources, has the
 * script written. It stops there: only an editor publishes.
 */
final readonly class SeriesDesk
{
    /** The news of a feed one episode is made of, the newest ones. */
    private const MAX_NEWS = 5;

    /** Longer than any draft takes: after that, the one who had the lock is gone. */
    private const LOCK_SECONDS = 600;

    public function __construct(
        private FeedReader $feeds,
        private SourceReader $reader,
        private Researcher $researcher,
        private Studio $studio,
        private Logbook $logbook,
        private LockFactory $locks,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return string the id of the draft
     *
     * @throws NothingNewException              when the feed has no news
     * @throws BusySeriesException
     * @throws UnreadableSourceException        when the feed cannot be read
     * @throws NothingFoundException            when no page could be read
     * @throws InvalidArgumentException         when the series is not configured well
     * @throws InvalidScriptException
     * @throws AgentException|PlatformException
     */
    public function draft(Series $series): string
    {
        if ($series->search && !$this->researcher->isAvailable()) {
            throw new InvalidArgumentException(\sprintf('The series "%s" searches the web for its sources: set TAVILY_API_KEY, or give it a feed.', $series->name));
        }

        $lock = $this->locks->createLock("series-{$series->name}", ttl: self::LOCK_SECONDS);
        if (!$lock->acquire()) {
            throw new BusySeriesException($series);
        }

        try {
            $items = null === $series->feed ? [] : $this->feeds->read($series->feed);
            $sources = $this->news($series, $items);
            if ($series->search) {
                $sources = $this->withResearch($series, $sources);
            }

            [$id] = $this->studio->draft(new Brief($series->topic, $sources, $series->minutes, $series->tone, hosts: $series->hosts));
            // only now: after a failure, the same news are there for the next try
            $this->logbook->save($series, new Progress($id, $this->clock->now(), array_column($items, 'url')));

            return $id;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param list<FeedItem> $items
     *
     * @return list<Source>
     */
    private function news(Series $series, array $items): array
    {
        if (null === $series->feed) {
            return [];
        }

        $seen = $this->logbook->progress($series)->seen ?? [];
        $news = array_filter($items, static fn (FeedItem $item) => !\in_array($item->url, $seen, true));
        if ([] === $news) {
            throw new NothingNewException($series);
        }

        $sources = [];
        foreach (\array_slice($news, 0, self::MAX_NEWS) as $item) {
            try {
                $sources[] = $this->reader->read($item->url);
            } catch (UnreadableSourceException) {
                // a site that turns readers away often says the essential in its feed
                if ('' !== $item->summary) {
                    $sources[] = new Source($item->title, u($item->summary)->truncate(SourceReader::MAX_CHARACTERS)->toString(), $item->url);
                }
            }
        }

        return [] === $sources && !$series->search ? throw new NothingFoundException($series->topic) : $sources;
    }

    /**
     * @param list<Source> $sources
     *
     * @return list<Source>
     */
    private function withResearch(Series $series, array $sources): array
    {
        $links = array_column($sources, 'url');
        try {
            foreach ($this->researcher->research($series->topic) as $found) {
                if (!\in_array($found->url, $links, true)) {
                    $sources[] = $found;
                }
            }
        } catch (NothingFoundException $e) {
            // the news of the feed are enough
            if ([] === $sources) {
                throw $e;
            }
        }

        return $sources;
    }
}
