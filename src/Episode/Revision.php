<?php

declare(strict_types=1);

namespace App\Episode;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the editor wants changed in a draft script.
 */
final class Revision
{
    public const MAX_CHARACTERS = 1000;

    #[Assert\NotBlank]
    #[Assert\Length(max: self::MAX_CHARACTERS)]
    public string $instructions = '';
}
