<?php

declare(strict_types=1);

namespace App\Episode;

use RuntimeException;

/**
 * A line of the script is said by a host who has no voice for the voice engine in use:
 * the script was drafted with another engine (VOICE_ENGINE).
 */
final class VoicelessHostException extends RuntimeException
{
    public function __construct(string $host, string $engine)
    {
        parent::__construct(\sprintf('%s has no voice for the voice engine "%s": draft the episode again with other hosts, or switch VOICE_ENGINE back.', $host, $engine));
    }
}
