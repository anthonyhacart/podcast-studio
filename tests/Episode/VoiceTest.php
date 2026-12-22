<?php

declare(strict_types=1);

namespace App\Tests\Episode;

use App\Episode\Clips;
use App\Episode\Line;
use App\Episode\Script;
use App\Episode\UnspeakableLineException;
use App\Episode\Voice;
use App\Episode\VoiceEngine;
use App\Episode\VoicelessHostException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\AI\Platform\Exception\ModelNotFoundException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Throwable;

/**
 * The voice on the bridges of Symfony AI, their HTTP client answering in place of each speech API.
 */
final class VoiceTest extends TestCase
{
    /** @var list<array{string, mixed}> the URL and the JSON body of each request */
    private array $requests = [];
    private ArrayAdapter $clips;

    protected function setUp(): void
    {
        $this->clips = new ArrayAdapter();
    }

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

        new VoiceEngine(Fixtures::VOICE_ENGINES, 'elevenlabs');
    }

    public function testALineHeardBeforeIsNotVoicedAgain(): void
    {
        $clip = self::mp3();
        $voice = $this->voice('voxtral', static fn () => new MockResponse((string) json_encode(['audio_data' => base64_encode($clip)])));

        self::assertSame($clip, $voice->speakLine(self::dialogue(), 2));
        self::assertSame([$clip, $clip], $voice->speak(self::dialogue()));

        self::assertSame(['It was fine.', 'What a final!'], $this->spoken());
    }

    public function testAnAnswerToAListenerIsNotKept(): void
    {
        $voice = $this->voice('voxtral', static fn () => new MockResponse((string) json_encode(['audio_data' => base64_encode(self::mp3())])));

        $voice->speak(self::dialogue(), keep: false);

        self::assertCount(2, $this->requests);
        self::assertSame([], array_filter($this->clips->getValues()));
    }

    public function testTheSameWordsWithAnotherVoiceOrEngineAreAnotherClip(): void
    {
        $answer = static fn () => new MockResponse(self::mp3(), ['response_headers' => ['content-type' => 'audio/mpeg']]);
        $voxtral = static fn () => new MockResponse((string) json_encode(['audio_data' => base64_encode(self::mp3())]));
        $line = static fn (string $emotion) => new Script('Episode', [new Line('paul', $emotion, 'What a final!', [])]);

        $this->voice('voxtral', $voxtral)->speakLine($line('neutral'), 1);
        $this->voice('voxtral', $voxtral)->speakLine($line('excited'), 1);
        $this->voice('openai', $answer)->speakLine($line('neutral'), 1);

        self::assertCount(3, $this->requests);
    }

    public function testARefusedLineIsTheOnlyOneToVoiceAgain(): void
    {
        $clip = self::mp3();
        $script = new Script('Episode', [new Line('paul', 'neutral', 'One.', []), new Line('jane', 'neutral', 'Two.', []), new Line('paul', 'neutral', 'Three.', [])]);
        // the second request is refused
        $voice = $this->voice('voxtral', function () use ($clip) {
            return 2 === \count($this->requests) ? new MockResponse('{"message": "no"}', ['http_code' => 422]) : new MockResponse((string) json_encode(['audio_data' => base64_encode($clip)]));
        });

        try {
            // the first line is not voiced again: the refused one keeps its number in the script
            $voice->speakLine($script, 1);
            $voice->speak($script);
            self::fail('The second line is refused.');
        } catch (UnspeakableLineException $e) {
            self::assertSame(2, $e->lineNumber);
            self::assertSame('Two.', $e->text);
        }

        self::assertCount(3, $voice->speak($script));
        self::assertSame(['One.', 'Two.', 'Three.', 'Two.'], $this->spoken());
    }

    public function testAReplayKeepsNoClip(): void
    {
        $clips = new Clips($this->clips, new VoiceEngine(Fixtures::VOICE_ENGINES, 'voxtral'), 'fixtures/cassettes/worlds-2026.json');

        $clips->keep('en_paul_neutral', 'Hello.', self::mp3());

        self::assertNull($clips->find('en_paul_neutral', 'Hello.'));
        self::assertSame([], $this->clips->getValues());
    }

    public function testAVoiceServerThatIsOffIsNotALineToRephrase(): void
    {
        $this->expectException(PlatformException::class);
        $this->expectExceptionMessage('The voice service cannot be reached.');

        $this->voice('local', static fn () => new MockResponse(info: ['error' => 'Could not connect to server']))->speak(self::dialogue());
    }

    public function testThereIsNoLineAfterTheLast(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The script has no line 3.');

        $this->voice('voxtral', static fn () => new MockResponse())->speakLine(self::dialogue(), 3);
    }

    /**
     * @return list<mixed> the text of each request
     */
    private function spoken(): array
    {
        return array_map(static fn (array $request) => \is_array($request[1]) ? $request[1]['input'] ?? null : null, $this->requests);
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

        return Fixtures::voice($engine, $http, $this->clips);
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
