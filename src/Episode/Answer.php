<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\AI\Platform\Contract\JsonSchema\Attribute\Schema;

/**
 * What the "responder" agent answers: the few lines the hosts say to a listener who interrupts them.
 */
final readonly class Answer
{
    /**
     * @param list<Line> $lines
     */
    public function __construct(
        #[Schema(description: 'What the two hosts say, 2 to 4 lines')]
        public array $lines,
    ) {
    }
}
