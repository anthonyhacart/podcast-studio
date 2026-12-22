<?php

declare(strict_types=1);

namespace App\Episode;

use App\Mailbox\Question;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What an editor asks the hosts for. Its rules hold wherever it comes from: the form
 * in the browser, an MCP client or a file (Studio::draft() checks them).
 */
final readonly class Brief
{
    public const MAX_TOPIC_CHARACTERS = 200;
    public const MAX_TONE_CHARACTERS = 100;
    public const MIN_MINUTES = 1;
    public const MAX_MINUTES = 5;

    /**
     * @param list<Source>   $sources
     * @param list<Question> $questions listener questions the episode answers
     * @param list<string>   $hosts     ids of the two hosts, none for the show's usual duo (Show::cast())
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: self::MAX_TOPIC_CHARACTERS)]
        public string $topic,
        #[Assert\Count(min: 1, minMessage: 'The hosts need a source: they only use the facts found there.')]
        #[Assert\Valid]
        public array $sources,
        #[Assert\Range(min: self::MIN_MINUTES, max: self::MAX_MINUTES)]
        public int $minutes = 2,
        #[Assert\Length(max: self::MAX_TONE_CHARACTERS)]
        public ?string $tone = null,
        public array $questions = [],
        public array $hosts = [],
    ) {
    }
}
