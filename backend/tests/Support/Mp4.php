<?php

namespace Tests\Support;

/** Builds minimal MP4 files whose movie header (moov/mvhd) carries a duration. */
final class Mp4
{
    public static function withDuration(int $timescale, int $duration, bool $moovAtEnd = false, int $version = 0): string
    {
        $mvhd = $version === 1
            ? "\x01\0\0\0".pack('J', 0).pack('J', 0).pack('N', $timescale).pack('J', $duration)
            : "\0\0\0\0".pack('N', 0).pack('N', 0).pack('N', $timescale).pack('N', $duration);

        $ftyp = self::box('ftyp', 'isom'.pack('N', 512).'isomiso2mp41');
        $moov = self::box('moov', self::box('mvhd', $mvhd.str_repeat("\0", 80)));
        $mdat = self::box('mdat', str_repeat('x', 64));

        return $moovAtEnd ? $ftyp.$mdat.$moov : $ftyp.$moov.$mdat;
    }

    private static function box(string $type, string $body): string
    {
        return pack('N', 8 + strlen($body)).$type.$body;
    }
}
