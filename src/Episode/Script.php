<?php

declare(strict_types=1);

namespace App\Episode;

use InvalidArgumentException;
use Symfony\AI\Platform\Contract\JsonSchema\Attribute\Schema;

final readonly class Script
{
    /**
     * @param list<Line> $lines
     */
    public function __construct(
        public string $title,
        public array $lines,
        #[Schema(description: 'Two sentences for the show notes: what the episode covers, only facts from the sources')]
        public string $summary = '',
    ) {
    }

    /**
     * @param int $number from 1
     *
     * @throws InvalidArgumentException when the script has no such line
     */
    public function line(int $number): Line
    {
        return $this->lines[$number - 1] ?? throw new InvalidArgumentException(\sprintf('The script has no line %d.', $number));
    }

    public function withLine(int $number, Line $line): self
    {
        $this->line($number);
        $lines = $this->lines;
        $lines[$number - 1] = $line;

        return new self($this->title, array_values($lines), $this->summary);
    }
}
