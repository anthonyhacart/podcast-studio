<?php

declare(strict_types=1);

namespace App\Series;

use RuntimeException;

/**
 * The feed of a series has nothing the last draft did not have: there is no episode to make.
 */
final class NothingNewException extends RuntimeException
{
    public function __construct(Series $series)
    {
        parent::__construct(\sprintf('Nothing new for the series "%s" since its last draft.', $series->name));
    }
}
