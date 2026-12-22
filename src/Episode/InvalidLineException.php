<?php

declare(strict_types=1);

namespace App\Episode;

use RuntimeException;

/**
 * The editor's own words for a line break a rule of the script (ScriptChecker).
 */
final class InvalidLineException extends RuntimeException
{
    /**
     * @param non-empty-list<string> $problems
     */
    public function __construct(
        public readonly array $problems,
    ) {
        parent::__construct("The line was not changed:\n- ".implode("\n- ", $problems));
    }
}
