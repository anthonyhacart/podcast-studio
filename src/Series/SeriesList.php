<?php

declare(strict_types=1);

namespace App\Series;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The series of the show, from the "app.series" parameter.
 */
final readonly class SeriesList
{
    /** @var array<string, Series> */
    public array $all;

    /**
     * @param array<string, array{topic: string, schedule: string, timezone?: string|null, feed?: string|null, search?: bool, minutes?: int, tone?: string|null, hosts?: list<string>}> $config
     *
     * @throws InvalidArgumentException when a name cannot be the one of a file
     */
    public function __construct(
        #[Autowire(param: 'app.series')] array $config,
    ) {
        $all = [];
        foreach ($config as $name => $series) {
            if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $name)) {
                throw new InvalidArgumentException(\sprintf('"%s" is not a name for a series: use lowercase letters, digits, "-" and "_".', $name));
            }
            $feed = $series['feed'] ?? null;
            $all[$name] = new Series(
                $name,
                $series['topic'],
                $series['schedule'],
                $series['timezone'] ?? null,
                $feed,
                // the feed is enough, unless the editor also wants a search
                $series['search'] ?? null === $feed,
                $series['minutes'] ?? 2,
                $series['tone'] ?? null,
                $series['hosts'] ?? [],
            );
        }
        $this->all = $all;
    }

    /**
     * @throws InvalidArgumentException when there is no such series
     */
    public function get(string $name): Series
    {
        return $this->all[$name] ?? throw new InvalidArgumentException([] === $this->all ? 'The show has no series yet: add one under "app.series" in config/services.yaml.' : \sprintf('"%s" is not a series of the show (series: %s).', $name, implode(', ', array_keys($this->all))));
    }
}
