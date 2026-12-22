<?php

declare(strict_types=1);

namespace App\Mailbox;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The form sent with a recorded question.
 */
final readonly class AskQuestion
{
    public const MAX_NAME_CHARACTERS = 40;

    public function __construct(
        #[Assert\Length(max: self::MAX_NAME_CHARACTERS)]
        public ?string $name = null,
    ) {
    }

    /**
     * The name the listener gave, if any.
     */
    public function name(): ?string
    {
        return '' === trim((string) $this->name) ? null : trim((string) $this->name);
    }
}
