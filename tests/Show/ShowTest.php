<?php

declare(strict_types=1);

namespace App\Tests\Show;

use App\Tests\Episode\Fixtures;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ShowTest extends TestCase
{
    public function testAnEpisodeHasTheUsualDuoUnlessItsEditorChooses(): void
    {
        self::assertSame(['paul', 'jane'], array_keys(Fixtures::show()->cast()));
    }

    public function testAnEditorChoosesTheTwoHosts(): void
    {
        $cast = Fixtures::show()->cast(['Oliver', 'jane']);

        self::assertSame(['oliver', 'jane'], array_keys($cast));
        self::assertSame('Oliver', $cast['oliver']->name);
    }

    public function testRefusesSomeoneWhoIsNotAHostOfTheShow(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"bob" is not a host of the show (hosts: paul, jane, oliver).');

        Fixtures::show()->cast(['paul', 'bob']);
    }

    /**
     * @param list<string> $hosts
     */
    #[TestWith([['paul']])]
    #[TestWith([['paul', 'paul']])]
    #[TestWith([['paul', 'jane', 'oliver']])]
    public function testAnEpisodeHasTwoHosts(array $hosts): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('An episode has two hosts, choose two among paul, jane, oliver.');

        Fixtures::show()->cast($hosts);
    }

    public function testOnlyTheHostsWithAVoiceForTheEngineInUseCanHost(): void
    {
        $show = Fixtures::show('local');

        // Oliver has no local voice: still a host of the show, for the episodes he made, but not one to choose
        self::assertSame(['paul', 'jane', 'oliver'], array_keys($show->hosts));
        self::assertSame(['paul', 'jane'], array_keys($show->voiced()));
        self::assertSame('expr-voice-2-m', $show->hosts['paul']->voiceFor('excited'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"oliver" has no voice for the voice engine in use (hosts: paul, jane).');

        $show->cast(['paul', 'oliver']);
    }

    public function testTheUsualDuoNeedsAVoiceForTheEngineInUse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The usual hosts need a "neutral" voice for the voice engine "elevenlabs": "paul", "jane" has none.');

        Fixtures::show('elevenlabs');
    }
}
