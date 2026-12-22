<?php

declare(strict_types=1);

namespace App\Tests\E2E;

use App\Episode\EpisodeRepository;
use App\Tests\Episode\Fixtures;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\PantherTestCase;

/**
 * The editor changes a line where it stands, without leaving the script.
 */
#[Group('e2e')]
final class EditLineE2ETest extends PantherTestCase
{
    private const ID = '20261104-100000-ed17';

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

    public function testChangesALineInPlace(): void
    {
        $client = self::createPantherClient(['port' => 9083, 'env' => ['APP_ENV' => 'test']]);
        $episodes = self::getContainer()->get(EpisodeRepository::class);
        $episodes->saveBrief(self::ID, Fixtures::brief());
        $episodes->saveScript(self::ID, Fixtures::script());

        $client->request('GET', '/studio/'.self::ID);
        $client->waitFor('#listen-2[aria-pressed="false"]', 10);
        $client->getMouse()->clickTo('#line-2 a.edit');
        $client->waitFor('#line-2 form', 10);
        // the rest of the script is still there
        self::assertSelectorExists('#listen-1');

        $client->submitForm('Save the line', ['line_edit[text]' => 'It was fine, I suppose, for a final that long and that loud.']);
        $client->waitForElementToContain('#line-2', 'It was fine, I suppose', 10);

        // back to a line one can hear, with the focus where the editor was
        $client->waitFor('#line-2 #listen-2[aria-pressed="false"]', 10);
        self::assertSelectorNotExists('#line-2 form');
        self::assertSame('Edit line 2', $client->executeScript('return document.activeElement.getAttribute("aria-label")'));
        self::assertSame('It was fine, I suppose, for a final that long and that loud.', $episodes->script(self::ID)->lines[1]->text);
    }
}
