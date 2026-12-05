<?php

declare(strict_types=1);

namespace App\Episode;

use InvalidArgumentException;

/**
 * The four bytes that start an MPEG layer III frame: they tell its sample rate, its size
 * and how long it plays.
 */
final readonly class Mp3FrameHeader
{
    // by MPEG version, as the header codes it: 3 is MPEG 1, 2 is MPEG 2, 0 is MPEG 2.5
    private const SAMPLE_RATES = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]];
    private const BITRATES_V1 = [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320];
    private const BITRATES_V2 = [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
    // 64 kbps for MPEG 2 (112 for MPEG 1): a frame of 208 bytes or more, room for a seek table
    private const HEADER_FRAME_BITRATE = 8;

    private function __construct(
        private int $bits,
        private int $version,
        public int $sampleRate,
    ) {
    }

    /**
     * @return self|null null when no frame starts at this byte
     *
     * @throws InvalidArgumentException when a frame starts there in a version or at a rate MP3 does not have
     */
    public static function at(string $mp3, int $pos): ?self
    {
        if ($pos + 4 > \strlen($mp3)) {
            return null;
        }
        $bits = (\ord($mp3[$pos]) << 24) | (\ord($mp3[$pos + 1]) << 16) | (\ord($mp3[$pos + 2]) << 8) | \ord($mp3[$pos + 3]);
        if (0xFFE00000 !== ($bits & 0xFFE00000)) {
            return null;
        }

        $version = ($bits >> 19) & 3;
        $header = new self($bits, $version, self::SAMPLE_RATES[$version][($bits >> 10) & 3] ?? throw new InvalidArgumentException("Unsupported MP3 frame at byte {$pos}."));

        // no bitrate, no frame: these bytes only look like a header
        return $header->frameSize() > 4 ? $header : null;
    }

    /**
     * The header of the frame that tells players the real length of a file made of frames
     * like this one (Mp3Joiner): same version, sample rate and channels, at a bitrate that
     * makes room for it, without padding nor checksum.
     */
    public function ofHeaderFrame(): self
    {
        return new self(($this->bits & ~0xF200) | (self::HEADER_FRAME_BITRATE << 12) | 0x10000, $this->version, $this->sampleRate);
    }

    public function bytes(): string
    {
        return pack('N', $this->bits);
    }

    /**
     * The size of the frame in bytes, header included.
     */
    public function frameSize(): int
    {
        $kbps = (3 === $this->version ? self::BITRATES_V1 : self::BITRATES_V2)[($this->bits >> 12) & 15] ?? 0;

        return intdiv(intdiv($this->samples(), 8) * 1000 * $kbps, $this->sampleRate) + (($this->bits >> 9) & 1);
    }

    public function seconds(): float
    {
        return $this->samples() / $this->sampleRate;
    }

    /**
     * The bytes between the header and the data of the frame, where a header frame leaves zeros.
     */
    public function sideInformationSize(): int
    {
        $mono = 3 === (($this->bits >> 6) & 3);

        return 3 === $this->version ? ($mono ? 17 : 32) : ($mono ? 9 : 17);
    }

    /**
     * 1,152 samples in a frame of MPEG 1, 576 for MPEG 2 and 2.5.
     */
    private function samples(): int
    {
        return 3 === $this->version ? 1152 : 576;
    }
}
