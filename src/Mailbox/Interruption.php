<?php

declare(strict_types=1);

namespace App\Mailbox;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The form sent with the question of a listener who stops an episode.
 */
final readonly class Interruption
{
    /**
     * @param float $at where they stopped it, in seconds
     */
    public function __construct(
        #[Assert\PositiveOrZero]
        public float $at = 0.0,
        public string $token = '',
    ) {
    }
}
