<?php

declare(strict_types=1);

namespace App\Episode;

use App\Show\Show;
use InvalidArgumentException;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Exception\ExceptionInterface as AgentException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;

/**
 * The hosts answer a listener who interrupts a published episode, from its sources, knowing
 * what the listener has heard. An answer that breaks the rules, or that the voices refuse, is
 * asked again once: someone is waiting.
 */
final readonly class Responder
{
    private const TRIES = 2;

    /** Low: the answer sticks to the sources. */
    private const TEMPERATURE = 0.2;

    public function __construct(
        #[Target('responder')] private AgentInterface $responder,
        private EpisodeRepository $episodes,
        private AnswerChecker $checker,
        private Rundown $rundown,
        private Transcript $transcript,
        private Voice $voice,
        private Mp3Joiner $joiner,
        private Show $show,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param float $at where the listener stopped the episode, in seconds
     *
     * @throws InvalidArgumentException         when a host of the episode no longer has a voice
     * @throws NoAnswerException
     * @throws AgentException|PlatformException when the hosts or their voices cannot be reached
     */
    public function answer(string $id, string $question, float $at): Reply
    {
        $brief = $this->episodes->brief($id);
        $messages = new MessageBag(Message::ofUser($this->request($id, $brief, $question, $at)));

        $refused = null;
        $problems = [];
        for ($try = 1; $try <= self::TRIES; ++$try) {
            $answer = $this->responder->call($messages, ['response_format' => Answer::class, 'temperature' => self::TEMPERATURE])->asObject(Answer::class);

            if ([] === $problems = $this->checker->check($answer, $brief)) {
                try {
                    [$mp3] = $this->joiner->join($this->voice->speak(new Script('', $answer->lines), keep: false));

                    return new Reply($answer->lines, $mp3);
                } catch (UnspeakableLineException $refused) {
                    $problems = [\sprintf('The voice service refused line %d, most likely its content moderation: rephrase it so that it cannot be read as targeting a group of people.', $refused->lineNumber)];
                }
            }

            $messages = $messages
                ->with(Message::ofAssistant((string) json_encode($answer)))
                ->with(Message::ofUser("Problems found in your answer:\n- ".implode("\n- ", $problems)));
        }

        throw new NoAnswerException($problems, $refused);
    }

    private function request(string $id, Brief $brief, string $question, float $at): string
    {
        $lines = $this->episodes->script($id)->lines;
        $heard = $this->transcript->linesStartedBefore((string) file_get_contents($this->episodes->transcriptPath($id)), $at);
        $soFar = $this->rundown->dialogue(\array_slice($lines, 0, $heard)) ?: "Nothing yet.\n";
        $next = $this->rundown->dialogue(\array_slice($lines, $heard)) ?: "Nothing, this was the end.\n";

        return <<<MESSAGE
            Today: {$this->clock->now()->format('l j F Y')}.
            Show: "{$this->show->title}", in language "{$this->show->language}".
            Hosts:
            {$this->rundown->hosts($brief)}
            Topic: {$brief->topic}

            Sources:

            {$this->rundown->sources($brief)}
            What the listener has heard so far:
            {$soFar}
            What comes next in the episode:
            {$next}
            The listener asks:
            {$question}
            MESSAGE;
    }
}
