<?php

declare(strict_types=1);

namespace App\Episode;

use InvalidArgumentException;

/**
 * The audio of an MP3 file: its frames, without the ID3v2 tag nor the Xing/Info header
 * frame, which would carry the length of this file into the one it is joined to.
 */
final readonly class Mp3Clip
{
    /**
     * @param list<int> $frameSizes the size of each frame, in bytes
     */
    private function __construct(
        public string $frames,
        public array $frameSizes,
        public float $seconds,
        public Mp3FrameHeader $firstHeader,
    ) {
    }

    /**
     * @throws InvalidArgumentException when the file has no MP3 audio frame
     */
    public static function fromFile(string $mp3): self
    {
        if (str_starts_with($mp3, 'ID3')) {
            // the size of the tag: four bytes of seven bits, after a header of ten bytes
            $mp3 = substr($mp3, 10 + ((\ord($mp3[6]) << 21) | (\ord($mp3[7]) << 14) | (\ord($mp3[8]) << 7) | \ord($mp3[9])));
        }

        $frames = '';
        $sizes = [];
        $seconds = 0.0;
        $first = null;
        for ($pos = 0, $length = \strlen($mp3); $pos + 4 <= $length;) {
            if (null === $header = Mp3FrameHeader::at($mp3, $pos)) {
                ++$pos;
                continue;
            }

            $frame = substr($mp3, $pos, $header->frameSize());
            $pos += $header->frameSize();
            if (str_contains(substr($frame, 0, 48), 'Xing') || str_contains(substr($frame, 0, 48), 'Info')) {
                continue;
            }
            $frames .= $frame;
            $sizes[] = \strlen($frame);
            $seconds += $header->seconds();
            $first ??= $header;
        }

        return new self($frames, $sizes, $seconds, $first ?? throw new InvalidArgumentException('A clip has no MP3 audio frame.'));
    }

    public function sampleRate(): int
    {
        return $this->firstHeader->sampleRate;
    }
}
