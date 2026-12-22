<?php

declare(strict_types=1);

namespace App\Episode;

use App\Show\Show;
use InvalidArgumentException;
use LogicException;
use Psr\Container\ContainerInterface;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Exception\ModelNotFoundException;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Exception\RuntimeException;
use Symfony\AI\Platform\Exception\ServerException;
use Symfony\AI\Platform\Message\Content\Text;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Speaks every line with the host's voice for its emotion, on the voice engine in use.
 * A line already voiced is not voiced again (Clips).
 */
final readonly class Voice
{
    /**
     * @param ContainerInterface $platforms the platforms the voice engines of "app.voice_engines" run on
     */
    public function __construct(
        #[AutowireLocator([
            'ai.platform.mistral' => new Autowire(service: 'ai.platform.mistral'),
            'ai.platform.openai' => new Autowire(service: 'ai.platform.openai'),
            'ai.platform.ollama' => new Autowire(service: 'ai.platform.ollama'),
        ])] private ContainerInterface $platforms,
        private VoiceEngine $engine,
        private Show $show,
        private Clips $clips,
    ) {
    }

    /**
     * @param bool $keep whether to keep the clips, for lines that will be voiced again
     *
     * @return list<string> one MP3 file content per line
     *
     * @throws VoicelessHostException   when a host of the script has no voice for the engine in use
     * @throws UnspeakableLineException when the voice service refuses a line
     * @throws ExceptionInterface       when the voice service cannot be reached, or does not know the key or the model
     */
    public function speak(Script $script, bool $keep = true): array
    {
        return array_values($this->voice($script->lines, $keep));
    }

    /**
     * @param int $number the number of the line in the script, from 1
     *
     * @return string an MP3 file content
     *
     * @throws InvalidArgumentException                                           when the script has no such line
     * @throws VoicelessHostException|UnspeakableLineException|ExceptionInterface as speak()
     */
    public function speakLine(Script $script, int $number): string
    {
        $i = $number - 1;

        return $this->voice([$i => $script->line($number)])[$i];
    }

    /**
     * @param array<int, Line> $lines by their index in the script
     *
     * @return array<int, string> the clips, in the order of the lines
     */
    private function voice(array $lines, bool $keep = true): array
    {
        $voices = [];
        foreach ($lines as $i => $line) {
            $host = $this->show->hosts[$line->host] ?? null;
            if (null === $host || !$host->speaks()) {
                throw new VoicelessHostException($host->name ?? $line->host, $this->engine->name);
            }
            $voices[$i] = $host->voiceFor($line->emotion);
        }

        $platform = $this->platforms->has($this->engine->platform) ? $this->platforms->get($this->engine->platform) : null;
        if (!$platform instanceof PlatformInterface) {
            throw new LogicException(\sprintf('The voice engine "%s" runs on "%s", which is not one of the platforms of %s.', $this->engine->name, $this->engine->platform, self::class));
        }

        $clips = [];
        foreach ($lines as $i => $line) {
            $clips[$i] = $this->clips->find($voices[$i], $line->text);
        }
        $missing = array_filter($lines, static fn (int $i) => null === $clips[$i], \ARRAY_FILTER_USE_KEY);

        foreach (array_chunk($missing, $this->engine->concurrency ?: max(1, \count($missing)), true) as $batch) {
            // start every request before reading any: the HTTP client runs them concurrently
            $results = [];
            foreach ($batch as $i => $line) {
                $results[$i] = $platform->invoke($this->engine->model, new Text($line->text), [
                    'voice' => $voices[$i],
                    ...$this->engine->options,
                ]);
            }

            $refused = null;
            foreach ($results as $i => $result) {
                try {
                    $clips[$i] = $result->asBinary();
                    if ($keep) {
                        $this->clips->keep($voices[$i], $batch[$i]->text, $clips[$i]);
                    }
                } catch (AuthenticationException|ModelNotFoundException|RateLimitExceededException|ServerException|TransportExceptionInterface $e) {
                    // a key or a model the service does not know, a quota, an outage: rephrasing the line would change
                    // nothing. The lines still on their way are given up, or each would fail in turn when forgotten
                    foreach ($results as $pending) {
                        $response = $pending->getRawResult()->getObject();
                        if ($response instanceof ResponseInterface) {
                            $response->cancel();
                        }
                    }

                    throw $e instanceof ExceptionInterface ? $e : new RuntimeException('The voice service cannot be reached.', previous: $e);
                } catch (ExceptionInterface $e) {
                    // the other lines of the batch are paid for: keep them for when this one is rephrased
                    $refused ??= new UnspeakableLineException($i + 1, $batch[$i]->text, $e);
                }
            }

            if (null !== $refused) {
                throw $refused;
            }
        }

        return array_filter($clips, \is_string(...));
    }
}
