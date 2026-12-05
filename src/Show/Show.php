<?php

declare(strict_types=1);

namespace App\Show;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The podcast and its hosts, as configured in the "app.show" parameter. An episode
 * is a dialogue: two of the hosts make it, the show's usual duo unless its editor
 * chooses others.
 */
final readonly class Show
{
    public string $title;
    public string $description;
    public string $author;
    public string $language;
    /** @var array<string, Host> every host of the show; an editor chooses among those with a voice (voiced()) */
    public array $hosts;
    /** @var list<string> the ids of the usual duo */
    public array $cast;

    /**
     * @param array{title: string, description: string, author: string, language: string, cast: list<string>, hosts: array<string, array{name: string, persona: string, voices: array<string, array<string, string>>}>} $config
     *
     * @throws InvalidArgumentException when a host of the usual duo has no voice for $engine, the voice engine in use
     */
    public function __construct(
        #[Autowire(param: 'app.show')] array $config,
        #[Autowire(env: 'VOICE_ENGINE')] string $engine,
    ) {
        $this->title = $config['title'];
        $this->description = $config['description'];
        $this->author = $config['author'];
        $this->language = $config['language'];
        $hosts = [];
        foreach ($config['hosts'] as $id => $host) {
            $hosts[$id] = new Host($id, $host['name'], $host['persona'], $host['voices'][$engine] ?? []);
        }
        $this->hosts = $hosts;
        if ([] !== $voiceless = array_diff($config['cast'], array_keys($this->voiced()))) {
            throw new InvalidArgumentException(\sprintf('The usual hosts need a "neutral" voice for the voice engine "%s": "%s" has none.', $engine, implode('", "', $voiceless)));
        }
        $this->cast = $config['cast'];
    }

    /**
     * The hosts an editor can choose: those with a voice for the voice engine in use.
     *
     * @return array<string, Host>
     */
    public function voiced(): array
    {
        return array_filter($this->hosts, static fn (Host $host): bool => $host->speaks());
    }

    /**
     * The two hosts of an episode.
     *
     * @param list<string> $ids the hosts its editor chose, none for the usual duo
     *
     * @return array<string, Host>
     *
     * @throws InvalidArgumentException when these are not two hosts of the show
     */
    public function cast(array $ids = []): array
    {
        $ids = array_values(array_unique(array_map(strtolower(...), [] === $ids ? $this->cast : $ids)));
        $voiced = array_keys($this->voiced());
        if ([] !== $unknown = array_diff($ids, array_keys($this->hosts))) {
            throw new InvalidArgumentException(\sprintf('"%s" is not a host of the show (hosts: %s).', implode('", "', $unknown), implode(', ', $voiced)));
        }
        if ([] !== $voiceless = array_diff($ids, $voiced)) {
            throw new InvalidArgumentException(\sprintf('"%s" has no voice for the voice engine in use (hosts: %s).', implode('", "', $voiceless), implode(', ', $voiced)));
        }
        if (2 !== \count($ids)) {
            throw new InvalidArgumentException(\sprintf('An episode has two hosts, choose two among %s.', implode(', ', $voiced)));
        }

        return [$ids[0] => $this->hosts[$ids[0]], $ids[1] => $this->hosts[$ids[1]]];
    }
}
