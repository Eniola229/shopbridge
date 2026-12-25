<?php

namespace App\Services\Ai\Media;

/** Reads the real length of an MP4 from its movie header, so billing uses what was made. */
class Mp4
{
    public static function seconds(string $bytes): ?float
    {
        $at = strpos($bytes, 'mvhd');
        if ($at === false || strlen($bytes) < $at + 36) {
            return null;
        }
        $v = ord($bytes[$at + 4]);
        // version/flags, then creation and modification times (4 or 8 bytes each), timescale, duration
        $p = $at + 8 + ($v === 1 ? 16 : 8);
        $scale = unpack('N', substr($bytes, $p, 4))[1];
        $length = $v === 1 ? unpack('J', substr($bytes, $p + 4, 8))[1] : unpack('N', substr($bytes, $p + 4, 4))[1];

        return $scale > 0 ? round($length / $scale, 2) : null;
    }
}
