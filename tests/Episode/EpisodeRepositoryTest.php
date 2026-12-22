<?php

declare(strict_types=1);

namespace App\Tests\Episode;

use App\Episode\EpisodeRepository;
use App\Episode\Published;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class EpisodeRepositoryTest extends TestCase
{
    private string $dir;
    private EpisodeRepository $episodes;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/episodes-'.bin2hex(random_bytes(4));
        $this->episodes = Fixtures::episodes($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testStoresTheBriefOfAnEpisode(): void
    {
        $id = $this->episodes->nextId();
        $this->episodes->saveBrief($id, Fixtures::brief());

        self::assertMatchesRegularExpression('/^20261104-100000-[0-9a-f]{4}$/', $id);
        self::assertFileExists("{$this->dir}/{$id}/brief.json");
        self::assertSame('Worlds 2026', $this->episodes->brief($id)->topic);
    }

    public function testListsTheDraftsNewestFirst(): void
    {
        $this->draft('20261103-090000-aaaa');
        $this->draft('20261104-083000-bbbb');
        $this->draft('20261104-090000-cccc');
        $this->episodes->savePublished('20261104-090000-cccc', new Published('20261104-090000-cccc', 'Episode', 60.0, new DateTimeImmutable('2026-11-04')), 'mp3', 'WEBVTT');
        // half an episode is not a draft: the review page needs both files
        $this->episodes->saveBrief('20261104-093000-dddd', Fixtures::brief());
        $this->episodes->saveScript('20261104-094500-eeee', Fixtures::script());

        $drafts = $this->episodes->drafts();

        self::assertSame(['20261104-083000-bbbb', '20261103-090000-aaaa'], array_column($drafts, 'id'));
        self::assertSame('Episode', $drafts[0]->title);
        self::assertSame('Worlds 2026', $drafts[0]->topic);
        self::assertSame('2026-11-04 08:30:00', $drafts[0]->createdAt->format('Y-m-d H:i:s'));
    }

    public function testRemovesOneEpisodeOnly(): void
    {
        $this->draft('20261103-090000-aaaa');
        $this->draft('20261104-083000-bbbb');

        $this->episodes->remove('20261103-090000-aaaa');

        self::assertDirectoryDoesNotExist("{$this->dir}/20261103-090000-aaaa");
        self::assertFileExists("{$this->dir}/20261104-083000-bbbb/script.json");
    }

    public function testNeverRemovesWhatIsNotAnEpisode(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not an episode id');

        $this->episodes->remove('..');
    }

    #[TestWith(['../../../etc/passwd'])]
    #[TestWith(['20261104-100000-abcd/../../x'])]
    #[TestWith([''])]
    public function testRejectsIdsThatAreNotEpisodeIds(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('is not an episode id');

        $this->episodes->script($id);
    }

    public function testSaysWhenAnEpisodeDoesNotExist(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Episode "20261104-100000-abcd" has no script.json.');

        $this->episodes->script('20261104-100000-abcd');
    }

    private function draft(string $id): void
    {
        $this->episodes->saveBrief($id, Fixtures::brief());
        $this->episodes->saveScript($id, Fixtures::script());
    }
}
