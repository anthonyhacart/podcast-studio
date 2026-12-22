<?php

declare(strict_types=1);

namespace App\Tests\Series;

use App\Episode\EpisodeRepository;
use App\Episode\PublicWebClient;
use App\Episode\Researcher;
use App\Episode\Source;
use App\Episode\SourceReader;
use App\Series\DraftSeries;
use App\Series\DraftSeriesHandler;
use App\Series\Series;
use App\Series\SeriesDesk;
use App\Series\SeriesSchedule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Symfony\AI\Agent\AgentInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Lock\LockFactory;

/**
 * A series prepares its draft from the news of a feed. The feed and its pages are served by the
 * test, with the very sources of the recorded brief: the hosts are the recorded Mistral responses.
 */
#[Group('cassette')]
final class SeriesTest extends KernelTestCase
{
    private const BRIEF = __DIR__.'/../../fixtures/briefs/worlds-2026.json';

    /** @var list<array{title: string, notes: string, url: string}> */
    private array $sources;
    private bool $pagesAreClosed = false;
    private bool $feedIsDown = false;

    protected function setUp(): void
    {
        $_SERVER['CASSETTE'] = 'fixtures/cassettes/worlds-2026.json';
        self::bootKernel();
        (new Filesystem())->remove([self::getContainer()->getParameter('app.episodes_dir'), self::getContainer()->getParameter('app.series_dir')]);
        /** @var array{sources: list<array{title: string, notes: string, url: string}>} $brief */
        $brief = json_decode((string) file_get_contents(self::BRIEF), true, flags: \JSON_THROW_ON_ERROR);
        $this->sources = $brief['sources'];
        $page = 0;
        self::getContainer()->set(PublicWebClient::class, new MockHttpClient(function (string $method, string $url) use (&$page): MockResponse {
            if ('https://example.com/feed.xml' === $url) {
                return $this->feedIsDown ? new MockResponse('', ['http_code' => 503]) : new MockResponse($this->feed(), ['response_headers' => ['Content-Type' => 'application/rss+xml']]);
            }
            $source = $this->sources[$page++];

            return $this->pagesAreClosed ? new MockResponse('', ['http_code' => 403]) : new MockResponse(
                \sprintf('<html><head><title>%s</title></head><body><p>%s</p></body></html>', htmlspecialchars($source['title']), htmlspecialchars($source['notes'])),
                ['response_headers' => ['Content-Type' => 'text/html; charset=UTF-8']],
            );
        }));
    }

    protected function tearDown(): void
    {
        unset($_SERVER['CASSETTE']);
        parent::tearDown();
    }

    public function testPreparesADraftOncePerNewsAndNeverPublishesIt(): void
    {
        $command = $this->command();

        self::assertSame(0, $command->execute(['name' => 'worlds']));
        $drafts = $this->episodes()->drafts();
        self::assertCount(1, $drafts);
        self::assertStringContainsString("/studio/{$drafts[0]->id}", $command->getDisplay());
        self::assertSame([], $this->episodes()->published());

        self::assertSame(0, $command->execute(['name' => 'worlds']));
        self::assertStringContainsString('Nothing new for the series "worlds"', $command->getDisplay());
        self::assertCount(1, $this->episodes()->drafts());
    }

    public function testReadsTheFeedWhenItsPagesAreClosed(): void
    {
        $this->pagesAreClosed = true;

        self::assertSame(0, $this->command()->execute(['name' => 'worlds']));

        $brief = $this->episodes()->brief($this->episodes()->drafts()[0]->id);
        self::assertEquals(array_map(static fn (array $source) => new Source($source['title'], $source['notes'], $source['url']), $this->sources), $brief->sources);
    }

    public function testAFailureLeavesTheNewsForTheNextTry(): void
    {
        $command = $this->command();
        $this->feedIsDown = true;
        self::assertSame(1, $command->execute(['name' => 'worlds']));
        self::assertStringContainsString('the site answered with an error 503', $command->getDisplay());

        $this->feedIsDown = false;
        self::assertSame(0, $command->execute(['name' => 'worlds']));
        self::assertCount(1, $this->episodes()->drafts());
    }

    public function testDoesNotPrepareTheSameDraftTwiceAtOnce(): void
    {
        $lock = self::getContainer()->get(LockFactory::class)->createLock('series-worlds');
        self::assertTrue($lock->acquire());

        try {
            $command = $this->command();
            self::assertSame(1, $command->execute(['name' => 'worlds']));
            self::assertStringContainsString('is already being prepared', $command->getDisplay());
        } finally {
            $lock->release();
        }
    }

    public function testSaysWhatASearchNeeds(): void
    {
        $container = self::getContainer();
        $container->set(Researcher::class, new Researcher(self::createStub(AgentInterface::class), $container->get(SourceReader::class), new MockClock(), ''));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('set TAVILY_API_KEY, or give it a feed');

        $container->get(SeriesDesk::class)->draft(new Series('ai', 'AI', '0 7 * * 1'));
    }

    public function testTheWorkerPreparesTheDraftOnSchedule(): void
    {
        $messages = self::getContainer()->get(SeriesSchedule::class)->getSchedule()->getRecurringMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('0 7 * * 1', (string) $messages[0]->getTrigger());

        $handle = self::getContainer()->get(DraftSeriesHandler::class);
        $handle(new DraftSeries('worlds'));
        // nothing new is not a failure
        $handle(new DraftSeries('worlds'));

        self::assertCount(1, $this->episodes()->drafts());
    }

    private function command(): CommandTester
    {
        self::assertNotNull(self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:series:draft'));
    }

    private function episodes(): EpisodeRepository
    {
        return self::getContainer()->get(EpisodeRepository::class);
    }

    private function feed(): string
    {
        $items = '';
        foreach ($this->sources as $source) {
            $items .= \sprintf('<item><title>%s</title><link>%s</link><description>%s</description></item>', htmlspecialchars($source['title']), $source['url'], htmlspecialchars($source['notes']));
        }

        return "<rss version=\"2.0\"><channel><title>Worlds</title>{$items}</channel></rss>";
    }
}
