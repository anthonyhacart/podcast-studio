<?php

declare(strict_types=1);

namespace App\Episode;

use RuntimeException;

/**
 * Something else is being done to the episode right now: recorded twice, it would pay for the
 * voices twice, and of two changes made at once to its script, one would be lost.
 */
final class BusyEpisodeException extends RuntimeException
{
    public function __construct(string $id)
    {
        parent::__construct(\sprintf('Episode "%s" is already being published or changed, wait for it to finish.', $id));
    }
}
