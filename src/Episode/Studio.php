<?php

declare(strict_types=1);

namespace App\Episode;

use App\Mailbox\Mailbox;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\AI\Agent\Exception\ExceptionInterface as AgentException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\AI\Store\IndexerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Throwable;

use function Symfony\Component\String\u;

/**
 * The editorial workflow: draft a script from a brief, revise or edit it, publish it
 * as audio, add it to the show's memory, and take the questions it answers out of the mailbox.
 */
final readonly class Studio
{
    public function __construct(
        private EpisodeRepository $episodes,
        private ScriptWriter $writer,
        private ScriptChecker $checker,
        private Voice $voice,
        private Mp3Joiner $joiner,
        private Transcript $transcript,
        private ClockInterface $clock,
        #[Target('archive')] private IndexerInterface $archive,
        private Mailbox $mailbox,
        private LockFactory $locks,
        private ValidatorInterface $validator,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{string, Script} the new episode id and its draft script
     *
     * @throws InvalidArgumentException         when the brief breaks one of its own rules (Brief, Source)
     * @throws InvalidScriptException
     * @throws AgentException|PlatformException
     */
    public function draft(Brief $brief): array
    {
        // a brief comes from an MCP client or a file as well as from the form: checked here, for all of them
        foreach ($this->validator->validate($brief) as $violation) {
            throw new InvalidArgumentException(\sprintf('The brief is not valid (%s): %s', $violation->getPropertyPath(), $violation->getMessage()));
        }

        $script = $this->writer->write($brief);
        $id = $this->episodes->nextId();
        $this->episodes->saveBrief($id, $brief);
        $this->episodes->saveScript($id, $script);

        return [$id, $script];
    }

    /**
     * @throws BusyEpisodeException|AlreadyPublishedException
     * @throws InvalidScriptException
     * @throws AgentException|PlatformException
     */
    public function revise(string $id, string $instructions): Script
    {
        $lock = $this->lockDraft($id);
        try {
            $script = $this->writer->revise($this->episodes->brief($id), $this->episodes->script($id), $instructions);
            $this->episodes->saveScript($id, $script);

            return $script;
        } finally {
            $lock->release();
        }
    }

    /**
     * Changes one line in the editor's own words, without the writer. Its host, its sources and its chapter stay.
     *
     * @param int         $number  the number of the line in the script, from 1
     * @param string      $current what the line says now, as the editor read it
     * @param string|null $emotion one of the host's, none to keep the one of the line
     *
     * @throws InvalidArgumentException                       when there is no such draft or line
     * @throws BusyEpisodeException|AlreadyPublishedException
     * @throws StaleLineException                             when the line no longer says $current
     * @throws InvalidLineException                           when the change breaks a rule of the script
     */
    public function editLine(string $id, int $number, string $current, string $text, ?string $emotion = null): Script
    {
        $lock = $this->lockDraft($id);
        try {
            $brief = $this->episodes->brief($id);
            $script = $this->episodes->script($id);
            $line = $script->line($number);
            // a browser and an MCP client do not send line breaks and spaces back as they got them
            if (!u($line->text)->collapseWhitespace()->equalsTo(u($current)->collapseWhitespace())) {
                throw new StaleLineException($number, $line->text);
            }

            $edited = $script->withLine($number, new Line($line->host, $emotion ?? $line->emotion, u($text)->collapseWhitespace()->toString(), $line->sources, $line->chapter));
            // only what this change breaks: the emotions of the other lines may be unknown to a voice engine chosen since
            if ([] !== $problems = array_values(array_diff($this->checker->check($edited, $brief), $this->checker->check($script, $brief)))) {
                throw new InvalidLineException($problems);
            }
            $this->episodes->saveScript($id, $edited);

            return $edited;
        } finally {
            $lock->release();
        }
    }

    /**
     * Voices one line of a draft, for the editor to hear it before publishing.
     *
     * @param int $number the number of the line in the script, from 1
     *
     * @return string an MP3 file content
     *
     * @throws InvalidArgumentException                        when there is no such draft or line
     * @throws AlreadyPublishedException
     * @throws UnspeakableLineException|VoicelessHostException when the line cannot be voiced
     * @throws PlatformException                               when the voices cannot be reached
     */
    public function listen(string $id, int $number): string
    {
        if ($this->episodes->isPublished($id)) {
            throw new AlreadyPublishedException($id);
        }

        return $this->voice->speakLine($this->episodes->script($id), $number);
    }

    /**
     * When the voice service refuses a line (its moderation flags lines on any topic,
     * sometimes wrongly), the writer rephrases that line and the episode is voiced again, once.
     *
     * @throws BusyEpisodeException|AlreadyPublishedException  when it is being published, or already is
     * @throws UnspeakableLineException|InvalidScriptException when a line is refused again, or its rewrite breaks the rules
     * @throws VoicelessHostException                          when a host of the script has no voice for the voice engine in use
     * @throws AgentException|PlatformException                when the writer or the voices cannot be reached
     */
    public function publish(string $id): Published
    {
        // checked under the lock: a second request waits for neither the voices nor the bill
        $lock = $this->lockDraft($id);
        try {
            return $this->voiceAndPublish($id);
        } finally {
            $lock->release();
        }
    }

    /**
     * Deletes a draft. The listener questions it answers stay in the mailbox, for another episode.
     *
     * @throws BusyEpisodeException|AlreadyPublishedException when it is being published, or already is
     */
    public function discard(string $id): void
    {
        $lock = $this->lockDraft($id);
        try {
            $this->episodes->remove($id);
        } finally {
            $lock->release();
        }
    }

    /**
     * One thing at a time is done to an episode, and only while it is a draft. The caller releases the lock.
     *
     * @throws BusyEpisodeException|AlreadyPublishedException
     */
    private function lockDraft(string $id): LockInterface
    {
        $lock = $this->locks->createLock("episode-{$id}");
        if (!$lock->acquire()) {
            throw new BusyEpisodeException($id);
        }
        if ($this->episodes->isPublished($id)) {
            $lock->release();

            throw new AlreadyPublishedException($id);
        }

        return $lock;
    }

    private function voiceAndPublish(string $id): Published
    {
        $script = $this->episodes->script($id);
        $rephrased = null;
        try {
            $clips = $this->voice->speak($script);
        } catch (UnspeakableLineException $e) {
            $script = $this->writer->revise($this->episodes->brief($id), $script, \sprintf(
                'The voice service refused line %d ("%s"), most likely its content moderation. Rephrase only that line, keeping its meaning, so that it cannot be read as targeting a group of people; keep every other line exactly as it is.',
                $e->lineNumber,
                $e->text,
            ));
            $this->episodes->saveScript($id, $script);
            $rephrased = \sprintf('Line %d, refused by the voice service, now reads: "%s"', $e->lineNumber, $script->lines[$e->lineNumber - 1]->text ?? '');
            $clips = $this->voice->speak($script);
        }

        [$mp3, $timings] = $this->joiner->join($clips);
        $episode = new Published($id, $script->title, [] === $timings ? 0.0 : $timings[array_key_last($timings)][1], $this->clock->now(), $rephrased, Chapter::fromScript($script, $timings));
        $this->episodes->savePublished($id, $episode, $mp3, $this->transcript->vtt($script, $timings));
        $this->mailbox->remove($this->episodes->brief($id)->questions);
        try {
            $this->archive->index($id);
        } catch (Throwable $e) {
            // the episode is out: a memory that cannot be reached must not make it look like a failure
            $this->logger->error('Episode {id} is published but not in the show\'s memory: rebuild it with "ai:store:index archive".', ['id' => $id, 'exception' => $e]);
        }

        return $episode;
    }
}
