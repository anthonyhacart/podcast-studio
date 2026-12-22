<?php

declare(strict_types=1);

namespace App\Episode;

/**
 * The rules of an answer to a listener: those of any line of the show, and short.
 */
final readonly class AnswerChecker
{
    private const MIN_LINES = 2;
    private const MAX_LINES = 4;

    public function __construct(
        private ScriptChecker $lines,
    ) {
    }

    /**
     * @return list<string> problems, empty when the answer is fine
     */
    public function check(Answer $answer, Brief $brief): array
    {
        $problems = $this->lines->checkLines($answer->lines, $brief);

        $count = \count($answer->lines);
        if ($count < self::MIN_LINES || $count > self::MAX_LINES) {
            $problems[] = \sprintf('The answer has %d lines, make %d to %d.', $count, self::MIN_LINES, self::MAX_LINES);
        }

        return $problems;
    }
}
