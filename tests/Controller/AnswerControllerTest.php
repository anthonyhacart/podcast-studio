<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Episode\Brief;
use App\Episode\EpisodeRepository;
use App\Episode\Line;
use App\Episode\Published;
use App\Episode\Script;
use App\Episode\Source;
use App\Episode\Transcript;
use App\Mailbox\Mailbox;
use App\Mailbox\Transcriber;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Symfony\AI\Platform\Bridge\Mistral\Factory as Mistral;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * A listener interrupts an episode, against the recorded transcription, answer and voices of
 * Mistral. Without the cassette, it records one (`make cassette`).
 */
#[Group('cassette')]
final class AnswerControllerTest extends WebTestCase
{
    private const QUESTION = __DIR__.'/../../fixtures/audio/question.mp3';
    private const BRIEF = __DIR__.'/../../fixtures/briefs/worlds-2026.json';
    private const ID = '20261104-100000-abcd';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $_SERVER['CASSETTE'] = 'fixtures/cassettes/answer.json';
        $this->client = self::createClient();
        $this->client->disableReboot();
        (new Filesystem())->remove([self::getContainer()->getParameter('app.episodes_dir'), self::getContainer()->getParameter('app.questions_dir')]);
        $limits = self::getContainer()->get('cache.rate_limiter');
        $limits->clear();
        $this->publish();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['CASSETTE']);
        parent::tearDown();
    }

    public function testTheHostsAnswerAndGoOnWithoutKeepingAnything(): void
    {
        $this->ask();

        self::assertResponseIsSuccessful();
        /** @var array{question: string, lines: list<array{host: string, text: string}>, audio: string} $reply */
        $reply = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertStringContainsString('Who do you think will win', $reply['question']);
        self::assertGreaterThanOrEqual(2, \count($reply['lines']));
        self::assertEqualsCanonicalizing(['Paul', 'Jane'], array_values(array_unique(array_column($reply['lines'], 'host'))));
        self::assertStringStartsWith('data:audio/mpeg;base64,', $reply['audio']);

        self::assertSame([], self::getContainer()->get(Mailbox::class)->waiting());
        self::assertCount(5, glob(self::getContainer()->getParameter('app.episodes_dir').'/'.self::ID.'/*') ?: []);
    }

    public function testAnswersALimitedNumberOfTimes(): void
    {
        $this->hear('');
        $this->ask();
        $this->ask();
        self::assertResponseStatusCodeSame(422);

        $this->ask();

        self::assertResponseStatusCodeSame(429);
        self::assertResponseHasHeader('Retry-After');
        self::assertStringContainsString('The hosts have answered you a lot already.', $this->error());
    }

    public function testTellsWhenTheHostsCannotBeReached(): void
    {
        $this->hear(null);

        $this->ask();

        self::assertResponseStatusCodeSame(502);
        self::assertSame('The hosts are not available right now. Try again in a moment.', $this->error());
    }

    public function testAnswersNothingForARequestComingFromAnotherSite(): void
    {
        $this->ask(server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testOnlyAPublishedEpisodeIsInterrupted(): void
    {
        $this->ask('20261104-100000-ffff');

        self::assertResponseStatusCodeSame(404);
    }

    public function testThePageOffersToInterruptAnEpisode(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorTextContains('.episode button[data-action="interrupt#toggle"]', 'Interrupt the hosts');
        self::assertSelectorExists('.episode [data-interrupt-url-value="/episodes/'.self::ID.'/answers"]');
    }

    /**
     * @param array<string, string> $server
     */
    private function ask(string $id = self::ID, array $server = []): void
    {
        $this->client->request('POST', "/episodes/{$id}/answers", ['at' => '12.5', 'token' => 'csrf-token'], ['audio' => new UploadedFile(self::QUESTION, 'question.mp3', test: true)], $server + ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    private function error(): string
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) && \is_string($data['error'] ?? null) ? $data['error'] : '';
    }

    /**
     * What the hosts hear, in place of the recording; null when the service is down.
     */
    private function hear(?string $text): void
    {
        $http = new MockHttpClient(static fn () => null === $text ? new MockResponse('{"message": "down"}', ['http_code' => 503]) : new MockResponse((string) json_encode(['text' => $text])));
        self::getContainer()->set(Transcriber::class, new Transcriber(Mistral::createPlatform('key', $http), 'voxtral-mini-transcribe-3-0'));
    }

    private function publish(): void
    {
        /** @var array{topic: string, sources: list<array{title: string, notes: string, url: string}>} $brief */
        $brief = json_decode((string) file_get_contents(self::BRIEF), true, flags: \JSON_THROW_ON_ERROR);
        $script = new Script('Worlds, the knockouts', [
            new Line('paul', 'excited', 'Eight teams left, one trophy, and it all ends in Brooklyn!', [1], 'The format'),
            new Line('jane', 'sarcasm', 'Do breathe, Paul. It is a quarterfinal, not the moon landing.', []),
            new Line('paul', 'happy', 'Wait until I tell you about the favourites.', [], 'The favourites'),
        ], 'Paul and Jane on the knockout stage.');
        $episodes = self::getContainer()->get(EpisodeRepository::class);
        $episodes->saveBrief(self::ID, new Brief($brief['topic'], array_map(static fn (array $source) => new Source($source['title'], $source['notes'], $source['url']), $brief['sources'])));
        $episodes->saveScript(self::ID, $script);
        $episodes->savePublished(self::ID, new Published(self::ID, $script->title, 16.0, new DateTimeImmutable('2026-11-04 10:00')), 'mp3', self::getContainer()->get(Transcript::class)->vtt($script, [[0.0, 5.0], [5.5, 11.0], [13.0, 16.0]]));
    }
}
