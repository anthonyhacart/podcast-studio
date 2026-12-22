<?php

declare(strict_types=1);

namespace App\Episode;

use App\Show\Show;

/**
 * What the agents who write for the hosts read about an episode: who hosts it and its numbered sources.
 */
final readonly class Rundown
{
    public function __construct(
        private Show $show,
    ) {
    }

    /**
     * One line per host of the episode.
     */
    public function hosts(Brief $brief): string
    {
        $hosts = '';
        foreach ($this->show->cast($brief->hosts) as $host) {
            $hosts .= \sprintf("- id \"%s\", %s: %s Emotions: %s.\n", $host->id, $host->name, $host->persona, implode(', ', array_keys($host->voices)));
        }

        return $hosts;
    }

    public function sources(Brief $brief): string
    {
        $sources = '';
        foreach ($brief->sources as $i => $source) {
            $sources .= \sprintf("[%d] %s%s\n%s\n\n", $i + 1, $source->title, $source->url ? " ({$source->url})" : '', $source->notes);
        }

        return $sources;
    }

    /**
     * @param list<Line> $lines
     */
    public function dialogue(array $lines): string
    {
        return implode('', array_map(fn (Line $line) => \sprintf("%s: %s\n", $this->show->hosts[$line->host]->name ?? $line->host, $line->text), $lines));
    }
}
