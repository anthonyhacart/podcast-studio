<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Episode\Chapter;
use App\Episode\EpisodeRepository;
use App\Episode\Published;
use App\Tests\Episode\Fixtures;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\PantherTestCase;

/**
 * A listener interrupts an episode with a real recording, of the fake microphone of Chrome.
 * The answer is the test's: the server would need Mistral for it (AnswerControllerTest).
 */
#[Group('e2e')]
final class InterruptE2ETest extends PantherTestCase
{
    private const ID = '20261104-100000-1e57';

    protected function setUp(): void
    {
        self::stopWebServer();
    }

    protected function tearDown(): void
    {
        self::stopWebServer();
        (new Filesystem())->remove(self::getContainer()->getParameter('app.episodes_dir').'/'.self::ID);
        parent::tearDown();
    }

    public function testTheEpisodeWaitsForTheAnswerThenGoesOn(): void
    {
        $client = self::createPantherClient([
            'port' => 9084,
            'env' => ['APP_ENV' => 'test'],
            'browser_arguments' => ['--headless=new', '--window-size=1200,1100', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', ...isset($_SERVER['PANTHER_NO_SANDBOX']) ? ['--no-sandbox'] : []],
        ]);
        $silence = (string) file_get_contents(Fixtures::PAUSE);
        $episodes = self::getContainer()->get(EpisodeRepository::class);
        $episodes->saveBrief(self::ID, Fixtures::brief());
        $episodes->saveScript(self::ID, Fixtures::script());
        $episodes->savePublished(self::ID, new Published(self::ID, 'Episode', 40.0, new DateTimeImmutable('2026-11-04'), null, [new Chapter('The format', 0.0)]), str_repeat($silence, 100), "WEBVTT\n");

        $client->request('GET', '/');
        $answer = 'data:audio/mpeg;base64,'.base64_encode(str_repeat($silence, 3));
        $client->executeScript(<<<JS
            window.fetch = async (url, { body }) => {
                window.asked = { url, at: Number(body.get('at')), size: body.get('audio').size, type: body.get('audio').type, paused: document.querySelector('.episode audio').paused };

                return Response.json({ question: 'Who wins?', lines: [{ host: 'Paul', text: 'T1 <b>again</b>!' }, { host: 'Jane', text: 'We shall see.' }], audio: '{$answer}' });
            };
            JS);
        $client->waitFor('[data-interrupt-target="button"]', 10);
        $playing = 'return !document.querySelector(".episode audio").paused && document.querySelector(".episode audio").currentTime > 0.2';
        // the listener starts from a chapter: browsers only play sound after a real click
        $client->getMouse()->clickTo('.chapters button');
        $client->wait(10)->until(static fn () => $client->executeScript($playing));

        $client->getMouse()->clickTo('[data-interrupt-target="button"]');
        $client->waitForElementToContain('[data-interrupt-target="button"]', 'Stop and ask', 10);
        self::assertTrue($client->executeScript('return document.querySelector(".episode audio").paused'));
        usleep(500_000);
        $client->getMouse()->clickTo('[data-interrupt-target="button"]');
        $client->waitForElementToContain('.exchange', 'We shall see.', 10);

        self::assertSelectorTextContains('.exchange', 'Who wins?');
        self::assertSelectorTextContains('.exchange', 'T1 <b>again</b>!');
        /** @var array{url: string, at: float, size: int, type: string, paused: bool} $asked */
        $asked = $client->executeScript('return window.asked');
        self::assertSame('/episodes/'.self::ID.'/answers', $asked['url']);
        self::assertGreaterThan(0.2, $asked['at']);
        self::assertGreaterThan(0, $asked['size']);
        self::assertStringStartsWith('audio/webm', $asked['type']);
        self::assertTrue($asked['paused']);

        // once the hosts have answered, the episode goes on
        $client->wait(10)->until(static fn () => $client->executeScript('return document.querySelector("[data-interrupt-target=answer]").ended && !document.querySelector(".episode audio").paused'));
    }
}
