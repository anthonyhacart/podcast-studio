<?php

declare(strict_types=1);

namespace App\Episode;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The lines already voiced, so that a line heard during the review is not voiced, nor billed,
 * again when the episode is published. The same words by the same voice are the same clip.
 *
 * With CASSETTE set it keeps nothing: a replay must send the very requests the recording sent.
 */
final readonly class Clips
{
    private bool $keeps;

    public function __construct(
        #[Autowire(service: 'cache.clips')] private CacheItemPoolInterface $pool,
        private VoiceEngine $engine,
        #[Autowire(env: 'default::CASSETTE')] ?string $cassette = null,
    ) {
        $this->keeps = null === $cassette || '' === $cassette;
    }

    public function find(string $voice, string $text): ?string
    {
        $clip = $this->keeps ? $this->pool->getItem($this->key($voice, $text))->get() : null;

        return \is_string($clip) ? $clip : null;
    }

    public function keep(string $voice, string $text, string $mp3): void
    {
        if ($this->keeps) {
            $this->pool->save($this->pool->getItem($this->key($voice, $text))->set($mp3));
        }
    }

    private function key(string $voice, string $text): string
    {
        return hash('sha256', serialize([$this->engine->name, $this->engine->model, $this->engine->options, $voice, $text]));
    }
}
