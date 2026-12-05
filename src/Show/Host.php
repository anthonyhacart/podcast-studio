<?php

declare(strict_types=1);

namespace App\Show;

use LogicException;

final readonly class Host
{
    /**
     * @param array<string, string> $voices emotion => voice id of the voice engine in use, none when the host has no voice for it
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $persona,
        public array $voices,
    ) {
    }

    public function speaks(): bool
    {
        return isset($this->voices['neutral']);
    }

    /**
     * @throws LogicException when the host has no voice for the voice engine in use
     */
    public function voiceFor(string $emotion): string
    {
        return $this->voices[$emotion] ?? $this->voices['neutral'] ?? throw new LogicException(\sprintf('%s has no voice for the voice engine in use.', $this->name));
    }
}
