<?php

declare(strict_types=1);

namespace App\Series;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Remembers where each series is, one JSON file each: the news of a feed make one draft only.
 */
final readonly class Logbook
{
    public function __construct(
        private Filesystem $filesystem,
        private SerializerInterface $serializer,
        #[Autowire(param: 'app.series_dir')] private string $dir,
    ) {
    }

    public function progress(Series $series): ?Progress
    {
        $path = $this->path($series);

        return $this->filesystem->exists($path) ? $this->serializer->deserialize($this->filesystem->readFile($path), Progress::class, JsonEncoder::FORMAT) : null;
    }

    public function save(Series $series, Progress $progress): void
    {
        $this->filesystem->dumpFile($this->path($series), $this->serializer->serialize($progress, JsonEncoder::FORMAT, [
            'json_encode_options' => \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES,
        ]));
    }

    private function path(Series $series): string
    {
        // SeriesList only lets names through that are safe here
        return "{$this->dir}/{$series->name}.json";
    }
}
