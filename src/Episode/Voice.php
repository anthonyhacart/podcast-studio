<?php

declare(strict_types=1);

namespace App\Episode;

use App\Show\Show;
use LogicException;
use Psr\Container\ContainerInterface;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\ExceptionInterface;
use Symfony\AI\Platform\Exception\ModelNotFoundException;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Exception\ServerException;
use Symfony\AI\Platform\Message\Content\Text;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Speaks every line with the host's voice for its emotion, on the voice engine in use.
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
    ) {
    }

    /**
     * @return list<string> one MP3 file content per line
     *
     * @throws VoicelessHostException   when a host of the script has no voice for the engine in use
     * @throws UnspeakableLineException when the voice service refuses a line
     * @throws ExceptionInterface       when the voice service cannot be reached, or does not know the key or the model
     */
    public function speak(Script $script): array
    {
        foreach ($script->lines as $line) {
            if (!($host = $this->show->hosts[$line->host] ?? null)?->speaks()) {
                throw new VoicelessHostException($host->name ?? $line->host, $this->engine->name);
            }
        }

        $platform = $this->platforms->has($this->engine->platform) ? $this->platforms->get($this->engine->platform) : null;
        if (!$platform instanceof PlatformInterface) {
            throw new LogicException(\sprintf('The voice engine "%s" runs on "%s", which is not one of the platforms of %s.', $this->engine->name, $this->engine->platform, self::class));
        }

        $clips = [];
        foreach (array_chunk($script->lines, $this->engine->concurrency ?: max(1, \count($script->lines)), true) as $lines) {
            // start every request before reading any: the HTTP client runs them concurrently
            $results = [];
            foreach ($lines as $i => $line) {
                $results[$i] = $platform->invoke($this->engine->model, new Text($line->text), [
                    'voice' => $this->show->hosts[$line->host]->voiceFor($line->emotion),
                    ...$this->engine->options,
                ]);
            }

            foreach ($results as $i => $result) {
                try {
                    $clips[] = $result->asBinary();
                } catch (ExceptionInterface $e) {
                    // the lines still on their way are given up, or each would fail in turn when forgotten
                    foreach ($results as $pending) {
                        $response = $pending->getRawResult()->getObject();
                        if ($response instanceof ResponseInterface) {
                            $response->cancel();
                        }
                    }

                    // a key or a model the service does not know, a quota, an outage: rephrasing the line would change nothing
                    throw $e instanceof AuthenticationException || $e instanceof ModelNotFoundException || $e instanceof RateLimitExceededException || $e instanceof ServerException ? $e : new UnspeakableLineException($i + 1, $script->lines[$i]->text, $e);
                }
            }
        }

        return $clips;
    }
}
