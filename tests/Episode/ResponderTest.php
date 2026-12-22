<?php

declare(strict_types=1);

namespace App\Tests\Episode;

use App\Episode\Answer;
use App\Episode\AnswerChecker;
use App\Episode\EpisodeRepository;
use App\Episode\Line;
use App\Episode\Mp3Joiner;
use App\Episode\NoAnswerException;
use App\Episode\Published;
use App\Episode\Responder;
use App\Episode\Rundown;
use App\Episode\Script;
use App\Episode\ScriptChecker;
use App\Episode\Transcript;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\ExecutionInterface;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\Role;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ResponderTest extends TestCase
{
    private const ID = '20261104-100000-abcd';

    private string $dir;
    private EpisodeRepository $episodes;
    /** @var list<string> what the agent is told, call by call */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/episodes-'.bin2hex(random_bytes(4));
        $this->episodes = Fixtures::episodes($this->dir);
        $script = new Script('Episode', [
            new Line('paul', 'neutral', 'What a final!', [1], 'The final'),
            new Line('jane', 'neutral', 'It was fine.', []),
            new Line('paul', 'neutral', 'And T1 did it again.', [2]),
        ], 'Paul and Jane on the final.');
        $this->episodes->saveBrief(self::ID, Fixtures::brief());
        $this->episodes->saveScript(self::ID, $script);
        $this->episodes->savePublished(self::ID, new Published(self::ID, 'Episode', 9.0, new DateTimeImmutable('2026-11-04')), 'mp3', (new Transcript(Fixtures::show()))->vtt($script, [[0.0, 2.0], [2.5, 5.0], [5.5, 9.0]]));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testAnswersFromTheSourcesKnowingWhatTheListenerHeard(): void
    {
        $reply = $this->responder([self::answer()])->answer(self::ID, 'Where is the final?', 3.0);

        self::assertSame(['In Brooklyn!', 'Bring a coat.'], array_column($reply->lines, 'text'));
        self::assertNotSame('', $reply->mp3);
        self::assertCount(1, $this->calls);
        self::assertStringContainsString("[1] Format\nFinal on 14 November at Barclays Center.", $this->calls[0]);
        self::assertStringContainsString("heard so far:\nPaul: What a final!\nJane: It was fine.\n\nWhat comes next in the episode:\nPaul: And T1 did it again.\n", $this->calls[0]);
        self::assertStringEndsWith("The listener asks:\nWhere is the final?", $this->calls[0]);
    }

    public function testKnowsWhenTheEpisodeHasNotStartedOrIsOver(): void
    {
        $responder = $this->responder([self::answer(), self::answer()]);

        $responder->answer(self::ID, 'Where is the final?', 0.0);
        $responder->answer(self::ID, 'Where is the final?', 9.0);

        self::assertStringContainsString("heard so far:\nNothing yet.\n", $this->calls[0]);
        self::assertStringContainsString("in the episode:\nNothing, this was the end.\n", $this->calls[1]);
    }

    public function testAsksAgainWhenTheAnswerBreaksTheRules(): void
    {
        $monologue = new Answer(array_fill(0, 5, new Line('paul', 'neutral', 'In Brooklyn!', [7])));

        $reply = $this->responder([$monologue, self::answer()])->answer(self::ID, 'Where is the final?', 3.0);

        self::assertCount(2, $reply->lines);
        self::assertStringContainsString('Line 1 cites source 7, which does not exist', $this->calls[1]);
        self::assertStringContainsString('Jane never speaks', $this->calls[1]);
        self::assertStringContainsString('The answer has 5 lines, make 2 to 4.', $this->calls[1]);
    }

    public function testAsksAgainWhenTheVoicesRefuseALine(): void
    {
        $reply = $this->responder([self::answer(), self::answer()], refusals: 1)->answer(self::ID, 'Where is the final?', 3.0);

        self::assertCount(2, $reply->lines);
        self::assertStringContainsString('The voice service refused line 1', $this->calls[1]);
    }

    public function testDoesNotKeepTheListenerWaitingForAThirdTry(): void
    {
        $this->expectException(NoAnswerException::class);
        $this->expectExceptionMessage('The answer has 0 lines');

        try {
            $this->responder([new Answer([]), new Answer([]), self::answer()])->answer(self::ID, 'Where is the final?', 3.0);
        } finally {
            self::assertCount(2, $this->calls);
        }
    }

    private static function answer(): Answer
    {
        return new Answer([new Line('paul', 'excited', 'In Brooklyn!', [1]), new Line('jane', 'sarcasm', 'Bring a coat.', [])]);
    }

    /**
     * @param list<Answer> $answers  what the agent answers, call by call
     * @param int          $refusals how many lines the voices refuse before they speak
     */
    private function responder(array $answers, int $refusals = 0): Responder
    {
        $agent = self::createStub(AgentInterface::class);
        $agent->method('call')->willReturnCallback(function (MessageBag $messages) use (&$answers): ExecutionInterface {
            $this->calls[] = $messages->latestAs(Role::User)->asText() ?? '';
            $execution = self::createStub(ExecutionInterface::class);
            $execution->method('asObject')->willReturn(array_shift($answers));

            return $execution;
        });
        $voices = new MockHttpClient(static function () use (&$refusals): MockResponse {
            return $refusals-- > 0 ? new MockResponse('{"message": "no"}', ['http_code' => 422]) : new MockResponse((string) json_encode(['audio_data' => base64_encode((string) file_get_contents(Fixtures::PAUSE))]));
        });
        $show = Fixtures::show();

        return new Responder(
            $agent,
            $this->episodes,
            new AnswerChecker(new ScriptChecker($show)),
            new Rundown($show),
            new Transcript($show),
            Fixtures::voice('voxtral', $voices),
            new Mp3Joiner(new Filesystem(), \dirname(Fixtures::PAUSE)),
            $show,
            new MockClock('2026-11-04 10:00'),
        );
    }
}
