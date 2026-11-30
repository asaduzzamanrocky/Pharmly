<?php

namespace App\Services\Images;

/**
 * A 64-bit "difference hash" of a picture: it is shrunk to 9 x 8 grey pixels and each bit says whether a pixel is brighter than its right
 * neighbour. Re-saved or resized copies of one picture get (nearly) the same hash, so duplicates can be found.
 */
class PerceptualHash
{
    /** Two hashes this many bits apart or closer count as the same picture. */
    public const SAME_WITHIN = 4;

    public static function of(string $bytes): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        $small = imagecreatetruecolor(9, 8);
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $src, 0, 0, 0, 0, 9, 8, imagesx($src), imagesy($src));
        $bits = '';
        for ($y = 0; $y < 8; $y++) {
            $row = [];
            for ($x = 0; $x < 9; $x++) {
                $c = imagecolorat($small, $x, $y);
                $row[] = (($c >> 16) & 0xFF) * 299 + (($c >> 8) & 0xFF) * 587 + ($c & 0xFF) * 114;
            }
            for ($x = 0; $x < 8; $x++) {
                $bits .= $row[$x] > $row[$x + 1] ? '1' : '0';
            }
        }
        imagedestroy($small);
        imagedestroy($src);

        $hex = '';
        foreach (str_split($bits, 4) as $nibble) {
            $hex .= dechex((int) bindec($nibble));
        }

        return $hex;
    }

    public static function distance(string $a, string $b): int
    {
        $d = 0;
        for ($i = 0; $i < 16; $i++) {
            $d += substr_count(decbin(hexdec($a[$i] ?? '0') ^ hexdec($b[$i] ?? '0')), '1');
        }

        return $d;
    }

    /**
     * Is there a picture like this one among the hashes? A plain, flat picture has a hash with almost no information, so such pictures only
     * match when the hashes are exactly equal.
     *
     * @param  iterable<string|null>  $others
     */
    public static function findSame(string $hash, iterable $others): bool
    {
        $ones = self::distance($hash, str_repeat('0', 16));
        $within = ($ones <= 6 || $ones >= 58) ? 0 : self::SAME_WITHIN;
        foreach ($others as $o) {
            if ($o !== null && $o !== '' && self::distance($hash, $o) <= $within) {
                return true;
            }
        }

        return false;
    }
}
