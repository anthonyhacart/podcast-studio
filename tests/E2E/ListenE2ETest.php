<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Episode\EpisodeRepository;
use App\Episode\Line;
use App\Episode\Script;
use App\Tests\Episode\Fixtures;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\PantherTestCase;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The editor hears the lines of a draft in a real browser, voiced by a server of the test.
 */
#[Group('e2e')]
final class ListenE2ETest extends PantherTestCase
{
    private const ID = '20261104-100000-abcd';
    private const VOICES = '127.0.0.1:9081';

    private Process $voices;

    protected function setUp(): void
    {
        // not the server of another test: this one has its own voice engine
        self::stopWebServer();
        $this->voices = new Process([(string) (new PhpExecutableFinder())->find(), '-S', self::VOICES, __DIR__.'/fixtures/speech-server.php']);
        $this->voices->start();
        $this->voices->waitUntil(static fn (string $type, string $output) => str_contains($output, 'started'));
    }

    protected function tearDown(): void
    {
        self::stopWebServer();
        $this->voices->stop();
        (new Filesystem())->remove(self::getContainer()->getParameter('app.episodes_dir').'/'.self::ID);
        parent::tearDown();
    }

    public function testPlaysALineStopsItAndTellsWhenOneIsRefused(): void
    {
        $client = self::createPantherClient(['port' => 9082, 'env' => ['APP_ENV' => 'test', 'VOICE_ENGINE' => 'local', 'LOCAL_VOICE_URL' => 'http://'.self::VOICES]]);
        $episodes = self::getContainer()->get(EpisodeRepository::class);
        $episodes->saveBrief(self::ID, Fixtures::brief());
        $episodes->saveScript(self::ID, new Script('Episode', [
            new Line('paul', 'neutral', 'What a final!', [1], 'The final'),
            new Line('jane', 'neutral', 'This line is forbidden.', [], null),
        ], 'Paul and Jane on the final.'));

        $client->request('GET', '/studio/'.self::ID);
        // the controller makes toggles of the buttons once it is there
        $client->waitFor('#listen-1[aria-pressed="false"]', 10);

        // the mouse, not a click() in a script: browsers only play sound after a gesture of the user
        $client->getMouse()->clickTo('#listen-1');
        $client->waitFor('#listen-1[aria-pressed="true"]', 10);

        $client->getMouse()->clickTo('#listen-1');
        $client->waitFor('#listen-1[aria-pressed="false"]', 10);

        $client->getMouse()->clickTo('#listen-2');
        $client->waitForElementToContain('#listen-status-2', 'The voice service refused this line', 10);
        self::assertSelectorExists('#listen-2[aria-pressed="false"]');
        self::assertSelectorNotExists('[aria-busy]');
    }
}
