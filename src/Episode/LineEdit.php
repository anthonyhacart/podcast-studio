<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A line of a draft in the editor's own words.
 */
final class LineEdit
{
    /**
     * @param string $current what the line said when the editor opened it
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: ScriptChecker::MAX_LINE_CHARACTERS)]
        public string $text = '',
        #[Assert\NotBlank]
        public string $emotion = '',
        public string $current = '',
    ) {
    }
}
