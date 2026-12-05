<?php

declare(strict_types=1);

namespace App\Tests\Episode;

use App\Episode\Line;
use App\Episode\LocalVoiceCatalog;
use App\Episode\Script;
use App\Episode\UnspeakableLineException;
use App\Episode\Voice;
use App\Episode\VoiceEngine;
use App\Episode\VoicelessHostException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Bridge\Mistral\Factory as Mistral;
use Symfony\AI\Platform\Bridge\Ollama\Factory as Ollama;
use Symfony\AI\Platform\Bridge\OpenAi\Factory as OpenAi;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\ModelNotFoundException;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Throwable;

/**
 * The voice on the bridges of Symfony AI, their HTTP client answering in place of each speech API.
 */
final class VoiceTest extends TestCase
{
    private const ENGINES = [
        'voxtral' => ['platform' => 'ai.platform.mistral', 'model' => 'voxtral-mini-tts-3-0', 'options' => [], 'concurrency' => 0],
        'openai' => ['platform' => 'ai.platform.openai', 'model' => 'gpt-4o-mini-tts', 'options' => ['response_format' => 'mp3'], 'concurrency' => 0],
        'local' => ['platform' => 'ai.platform.ollama', 'model' => 'kittentts', 'options' => ['response_format' => 'mp3'], 'concurrency' => 2],
    ];

    /** @var list<array{string, mixed}> the URL and the JSON body of each request */
    private array $requests = [];

    public function testVoxtralSpeaksEachLineWithTheVoiceOfItsEmotion(): void
    {
        $clip = self::mp3();

        $clips = $this->voice('voxtral', static fn () => new MockResponse((string) json_encode(['audio_data' => base64_encode($clip)])))->speak(self::dialogue());

        self::assertSame([$clip, $clip], $clips);
        self::assertSame([
            ['https://api.mistral.ai/v1/audio/speech', ['voice_id' => 'en_paul_excited', 'model' => 'voxtral-mini-tts-3-0', 'input' => 'What a final!']],
            ['https://api.mistral.ai/v1/audio/speech', ['voice_id' => 'gb_jane_neutral', 'model' => 'voxtral-mini-tts-3-0', 'input' => 'It was fine.']],
        ], $this->requests);
    }

    public function testOpenAiSpeaksWithTheOneVoiceOfEachHost(): void
    {
        $clip = self::mp3();

        $clips = $this->voice('openai', static fn () => new MockResponse($clip, ['response_headers' => ['content-type' => 'audio/mpeg']]))->speak(self::dialogue());

        self::assertSame([$clip, $clip], $clips);
        self::assertSame([
            ['https://api.openai.com/v1/audio/speech', ['voice' => 'ash', 'response_format' => 'mp3', 'model' => 'gpt-4o-mini-tts', 'input' => 'What a final!']],
            ['https://api.openai.com/v1/audio/speech', ['voice' => 'fable', 'response_format' => 'mp3', 'model' => 'gpt-4o-mini-tts', 'input' => 'It was fine.']],
        ], $this->requests);
    }

    public function testALocalServerSpeaksTwoLinesAtATime(): void
    {
        $clip = self::mp3();

        $clips = $this->voice('local', static fn () => new MockResponse($clip, ['response_headers' => ['content-type' => 'audio/mpeg']]))->speak(Fixtures::script());

        self::assertSame(array_fill(0, 10, $clip), $clips);
        // no question to Ollama about the model first: any server with the speech API of OpenAI answers
        self::assertSame(['http://127.0.0.1:3900/v1/audio/speech', ['voice' => 'expr-voice-2-m', 'response_format' => 'mp3', 'model' => 'kittentts', 'input' => 'word word word word word word word word word word word word word word word']], $this->requests[0]);
        self::assertSame(['voice' => 'expr-voice-2-f', 'response_format' => 'mp3', 'model' => 'kittentts', 'input' => 'word word word word word word word word word word word word word word word'], $this->requests[1][1]);
        self::assertCount(10, $this->requests);
    }

    public function testRefusesAScriptDraftedForAHostWithoutAVoiceForTheEngine(): void
    {
        $script = new Script('Episode', [new Line('oliver', 'curious', 'Once upon a time.', [], 'The story')], 'Oliver alone.');

        $this->expectException(VoicelessHostException::class);
        $this->expectExceptionMessage('Oliver has no voice for the voice engine "local"');

        try {
            $this->voice('local', static fn () => new MockResponse(self::mp3()))->speak($script);
        } finally {
            self::assertSame([], $this->requests, 'nothing is voiced');
        }
    }

    /**
     * @param class-string<Throwable> $expected
     */
    #[TestWith([422, UnspeakableLineException::class])]
    #[TestWith([404, ModelNotFoundException::class])]
    #[TestWith([401, AuthenticationException::class])]
    public function testOnlyARefusedLineIsOneToRephrase(int $status, string $expected): void
    {
        $this->expectException($expected);

        $this->voice('voxtral', static fn () => new MockResponse('{"message": "no"}', ['http_code' => $status]))->speak(self::dialogue());
    }

    public function testRefusesAnEngineThatIsNotConfigured(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"elevenlabs" is not a voice engine (VOICE_ENGINE: voxtral, openai, local).');

        new VoiceEngine(self::ENGINES, 'elevenlabs');
    }

    /**
     * @param callable(): MockResponse $answer what the speech API answers to each request
     */
    private function voice(string $engine, callable $answer): Voice
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            $this->requests[] = [$url, \is_string($body = $options['body'] ?? null) ? json_decode($body, true) : null];

            return $answer();
        });

        return new Voice(
            new ServiceLocator([
                'ai.platform.mistral' => static fn () => Mistral::createPlatform('key', $http),
                'ai.platform.openai' => static fn () => OpenAi::createPlatform('sk-key', $http),
                'ai.platform.ollama' => static fn () => Ollama::createPlatform('http://127.0.0.1:3900', httpClient: $http, modelCatalog: new LocalVoiceCatalog()),
            ]),
            new VoiceEngine(self::ENGINES, $engine),
            Fixtures::show($engine),
        );
    }

    private static function dialogue(): Script
    {
        return new Script('Episode', [
            new Line('paul', 'excited', 'What a final!', [], 'The final'),
            new Line('jane', 'neutral', 'It was fine.', [], null),
        ], 'Paul and Jane on the final.');
    }

    private static function mp3(): string
    {
        return (string) file_get_contents(Fixtures::PAUSE);
    }
}
