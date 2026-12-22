<?php

declare(strict_types=1);

namespace App\Series;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Prepares the draft when its time comes. A failure is logged by the worker, which goes on
 * with the other series; this one is tried again at its next date.
 */
#[AsMessageHandler]
final readonly class DraftSeriesHandler
{
    public function __construct(
        private SeriesList $series,
        private SeriesDesk $desk,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(DraftSeries $message): void
    {
        try {
            $id = $this->desk->draft($this->series->get($message->name));
            $this->logger->info('Draft {id} of the series "{series}" waits for its review in the studio.', ['id' => $id, 'series' => $message->name]);
        } catch (NothingNewException|BusySeriesException $e) {
            $this->logger->info($e->getMessage());
        }
    }
}
