<?php

declare(strict_types=1);

namespace App\Tests\Episode;

use App\Episode\Brief;
use App\Episode\Clips;
use App\Episode\EpisodeRepository;
use App\Episode\Line;
use App\Episode\LocalVoiceCatalog;
use App\Episode\Script;
use App\Episode\Source;
use App\Episode\Voice;
use App\Episode\VoiceEngine;
use App\Show\Show;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\AI\Platform\Bridge\Mistral\Factory as Mistral;
use Symfony\AI\Platform\Bridge\Ollama\Factory as Ollama;
use Symfony\AI\Platform\Bridge\OpenAi\Factory as OpenAi;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\PropertyInfo\Extractor\PhpStanExtractor;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class Fixtures
{
    public const PAUSE = __DIR__.'/../../resources/audio/pause-22050.mp3';

    public const VOICE_ENGINES = [
        'voxtral' => ['platform' => 'ai.platform.mistral', 'model' => 'voxtral-mini-tts-3-0', 'options' => [], 'concurrency' => 0],
        'openai' => ['platform' => 'ai.platform.openai', 'model' => 'gpt-4o-mini-tts', 'options' => ['response_format' => 'mp3'], 'concurrency' => 0],
        'local' => ['platform' => 'ai.platform.ollama', 'model' => 'kittentts', 'options' => ['response_format' => 'mp3'], 'concurrency' => 2],
    ];

    public static function show(string $engine = 'voxtral'): Show
    {
        return new Show([
            'title' => 'Test Show',
            'description' => 'A show for tests.',
            'author' => 'Tests',
            'language' => 'en',
            'cast' => ['paul', 'jane'],
            'hosts' => [
                'paul' => ['name' => 'Paul', 'persona' => 'The enthusiast.', 'voices' => ['voxtral' => ['neutral' => 'en_paul_neutral', 'excited' => 'en_paul_excited'], 'openai' => ['neutral' => 'ash'], 'local' => ['neutral' => 'expr-voice-2-m']]],
                'jane' => ['name' => 'Jane', 'persona' => 'The analyst.', 'voices' => ['voxtral' => ['neutral' => 'gb_jane_neutral', 'sarcasm' => 'gb_jane_sarcasm'], 'openai' => ['neutral' => 'fable'], 'local' => ['neutral' => 'expr-voice-2-f']]],
                'oliver' => ['name' => 'Oliver', 'persona' => 'The storyteller.', 'voices' => ['voxtral' => ['neutral' => 'gb_oliver_neutral', 'curious' => 'gb_oliver_curious']]],
            ],
        ], $engine);
    }

    /**
     * A repository in $dir, its clock on 4 November 2026 at 10:00.
     */
    public static function episodes(string $dir): EpisodeRepository
    {
        $serializer = new Serializer([new ArrayDenormalizer(), new DateTimeNormalizer(), new ObjectNormalizer(propertyTypeExtractor: new PhpStanExtractor())], [new JsonEncoder()]);

        return new EpisodeRepository(new Filesystem(), $serializer, new MockClock('2026-11-04 10:00:00'), $dir);
    }

    /**
     * The voice on the real bridges, $http answering in place of each speech API.
     */
    public static function voice(string $engine, HttpClientInterface $http, CacheItemPoolInterface $clips = new ArrayAdapter()): Voice
    {
        $voiceEngine = new VoiceEngine(self::VOICE_ENGINES, $engine);

        return new Voice(
            new ServiceLocator([
                'ai.platform.mistral' => static fn () => Mistral::createPlatform('key', $http),
                'ai.platform.openai' => static fn () => OpenAi::createPlatform('sk-key', $http),
                'ai.platform.ollama' => static fn () => Ollama::createPlatform('http://127.0.0.1:3900', httpClient: $http, modelCatalog: new LocalVoiceCatalog()),
            ]),
            $voiceEngine,
            self::show($engine),
            new Clips($clips, $voiceEngine),
        );
    }

    public static function brief(int $minutes = 1): Brief
    {
        return new Brief('Worlds 2026', [
            new Source('Format', 'Final on 14 November at Barclays Center.'),
            new Source('Teams', 'T1 are the three-time defending champions.'),
        ], $minutes);
    }

    /**
     * A script of about $words words in two chapters, the first line citing source 1.
     */
    public static function script(int $words = 150): Script
    {
        $lines = [];
        for ($i = 0; $i < 10; ++$i) {
            $lines[] = new Line(0 === $i % 2 ? 'paul' : 'jane', 'neutral', trim(str_repeat('word ', intdiv($words, 10))), 0 === $i ? [1] : [], match ($i) {
                0 => 'The format',
                5 => 'The favourites',
                default => null,
            });
        }

        return new Script('Episode', $lines, 'Paul and Jane on the knockout stage.');
    }
}
