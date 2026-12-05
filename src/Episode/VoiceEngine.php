<?php

declare(strict_types=1);

namespace App\Episode;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Who speaks the lines: the engine VOICE_ENGINE picks among those of the "app.voice_engines"
 * parameter (Voxtral, OpenAI, or a model on your machine).
 */
final readonly class VoiceEngine
{
    /** @var non-empty-string the service id of its Symfony AI platform */
    public string $platform;
    /** @var non-empty-string */
    public string $model;
    /** @var array<string, mixed> sent to the speech API with every line */
    public array $options;
    /** @var int<0, max> how many lines are voiced at a time, 0 for all at once */
    public int $concurrency;

    /**
     * @param array<string, array{platform: non-empty-string, model: non-empty-string, options?: array<string, mixed>, concurrency?: int<0, max>}> $engines
     *
     * @throws InvalidArgumentException when no engine has that name
     */
    public function __construct(
        #[Autowire(param: 'app.voice_engines')] array $engines,
        #[Autowire(env: 'VOICE_ENGINE')] public string $name,
    ) {
        $engine = $engines[$name] ?? throw new InvalidArgumentException(\sprintf('"%s" is not a voice engine (VOICE_ENGINE: %s).', $name, implode(', ', array_keys($engines))));
        $this->platform = $engine['platform'];
        $this->model = $engine['model'];
        $this->options = $engine['options'] ?? [];
        $this->concurrency = $engine['concurrency'] ?? 0;
    }
}
