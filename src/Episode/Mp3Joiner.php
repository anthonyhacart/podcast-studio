<?php

declare(strict_types=1);

namespace App\Episode;

use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Joins MP3 clips: their frames one after the other, a short pause between two clips, behind
 * a header frame that tells players the real length. No ffmpeg needed, as long as the clips
 * share a sample rate (22,050 Hz for Voxtral; other engines have theirs): the pause is the
 * silence recorded at that rate, resources/audio/pause-<rate>.mp3, mono.
 */
final readonly class Mp3Joiner
{
    public function __construct(
        private Filesystem $filesystem,
        #[Autowire('%kernel.project_dir%/resources/audio')] private string $pauseDir,
    ) {
    }

    /**
     * @param list<string> $clips MP3 file contents, in order
     *
     * @return array{string, list<array{float, float}>} the joined MP3, and when each clip starts and ends, in seconds
     *
     * @throws InvalidArgumentException when the clips have different sample rates, or one no pause was recorded at
     */
    public function join(array $clips): array
    {
        if ([] === $clips) {
            return ['', []];
        }

        $clips = array_map(Mp3Clip::fromFile(...), $clips);
        $pause = $this->pauseAt($clips[0]->sampleRate());

        $audio = '';
        $frameSizes = [];
        $timings = [];
        $seconds = 0.0;
        foreach ($clips as $i => $clip) {
            if ($clip->sampleRate() !== $pause->sampleRate()) {
                throw new InvalidArgumentException(\sprintf('Clip %d is at %d Hz and the ones before at %d Hz: clips must share a sample rate.', $i + 1, $clip->sampleRate(), $pause->sampleRate()));
            }
            if ($i > 0) {
                $audio .= $pause->frames;
                $frameSizes[] = $pause->frameSizes;
                $seconds += $pause->seconds;
            }
            $audio .= $clip->frames;
            $frameSizes[] = $clip->frameSizes;
            $timings[] = [$seconds, $seconds += $clip->seconds];
        }

        return [$this->headerFrame($clips[0]->firstHeader, array_merge(...$frameSizes), \strlen($audio)).$audio, $timings];
    }

    private function pauseAt(int $sampleRate): Mp3Clip
    {
        if (!$this->filesystem->exists($path = "{$this->pauseDir}/pause-{$sampleRate}.mp3")) {
            throw new InvalidArgumentException(\sprintf('The voices answer clips at %d Hz and there is no pause at that rate: add %s, a short mono silence.', $sampleRate, $path));
        }

        return Mp3Clip::fromFile($this->filesystem->readFile($path));
    }

    /**
     * The Xing header frame of a file whose frames have different bitrates, as the voices'
     * have: without it a player guesses the length from the bitrate of the first frame
     * (a browser showed 6:10 for an episode of 1:58). It gives the number of frames,
     * the size of the file and a seek table; players do not play it.
     *
     * @param Mp3FrameHeader $first      the header of the first frame of the audio
     * @param list<int>      $frameSizes the size of each frame of the audio, in bytes
     */
    private function headerFrame(Mp3FrameHeader $first, array $frameSizes, int $audioBytes): string
    {
        $header = $first->ofHeaderFrame();
        $bytes = $header->frameSize() + $audioBytes;

        // where each frame starts in the file
        $offsets = [];
        $offset = $header->frameSize();
        foreach ($frameSizes as $size) {
            $offsets[] = $offset;
            $offset += $size;
        }
        // the seek table: where the frame at each percent of the duration starts, as a fraction of the file out of 256
        $seekTable = [];
        for ($percent = 0; $percent < 100; ++$percent) {
            $seekTable[] = min(255, intdiv(256 * $offsets[intdiv($percent * \count($frameSizes), 100)], $bytes));
        }

        // after the side information, the tag and its flags (7): it has the frame count, the byte count and the seek table
        $tag = 'Xing'.pack('N3C100', 7, \count($frameSizes), $bytes, ...$seekTable);

        return str_pad($header->bytes().str_repeat("\0", $header->sideInformationSize()).$tag, $header->frameSize(), "\0");
    }
}
