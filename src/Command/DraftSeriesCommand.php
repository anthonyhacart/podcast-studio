<?php

declare(strict_types=1);

namespace App\Command;

use App\Episode\InvalidScriptException;
use App\Episode\NothingFoundException;
use App\Episode\UnreadableSourceException;
use App\Series\BusySeriesException;
use App\Series\NothingNewException;
use App\Series\SeriesDesk;
use App\Series\SeriesList;
use InvalidArgumentException;
use Symfony\AI\Agent\Exception\ExceptionInterface as AgentException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What the worker does on schedule, now, or from the cron of the machine.
 */
#[AsCommand('app:series:draft', 'Prepare the next draft of a series, for you to review in the studio')]
final readonly class DraftSeriesCommand
{
    public function __construct(
        private SeriesList $series,
        private SeriesDesk $desk,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Name of the series, under "app.series" in config/services.yaml')] string $name,
    ): int {
        try {
            $id = $this->desk->draft($this->series->get($name));
        } catch (NothingNewException $e) {
            $io->note($e->getMessage());

            return Command::SUCCESS;
        } catch (InvalidArgumentException|BusySeriesException|UnreadableSourceException|NothingFoundException|InvalidScriptException|AgentException|PlatformException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Draft %s waits for your review at /studio/%1$s', $id));

        return Command::SUCCESS;
    }
}
