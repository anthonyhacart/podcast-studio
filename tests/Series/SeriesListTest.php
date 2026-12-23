<?php

declare(strict_types=1);

namespace App\Tests\Series;

use App\Series\SeriesList;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class SeriesListTest extends TestCase
{
    public function testSearchesTheWebUnlessAFeedIsEnough(): void
    {
        $list = new SeriesList([
            'web' => ['topic' => 'AI', 'schedule' => '0 7 * * 1'],
            'feed' => ['topic' => 'AI', 'schedule' => '0 7 * * 1', 'feed' => 'https://example.com/feed.xml'],
            'both' => ['topic' => 'AI', 'schedule' => '0 7 * * 1', 'feed' => 'https://example.com/feed.xml', 'search' => true],
        ]);

        self::assertSame(['web' => true, 'feed' => false, 'both' => true], array_map(static fn ($series) => $series->search, $list->all));
    }

    public function testTellsWhichSeriesThereAre(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"weekly" is not a series of the show (series: ai, php).');

        (new SeriesList(['ai' => ['topic' => 'AI', 'schedule' => '0 7 * * 1'], 'php' => ['topic' => 'PHP', 'schedule' => '0 7 * * 1']]))->get('weekly');
    }

    public function testRefusesANameThatCannotBeAFile(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SeriesList(['../weekly' => ['topic' => 'AI', 'schedule' => '0 7 * * 1']]);
    }
}
