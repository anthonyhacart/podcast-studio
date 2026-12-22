<?php

declare(strict_types=1);

namespace App\Episode;

use RuntimeException;
use Throwable;

/**
 * The hosts did not find an answer that follows the rules of the show, even at the second try.
 */
final class NoAnswerException extends RuntimeException
{
    /**
     * @param list<string> $problems
     */
    public function __construct(array $problems, ?Throwable $previous = null)
    {
        parent::__construct("The hosts could not answer:\n- ".implode("\n- ", $problems), previous: $previous);
    }
}
