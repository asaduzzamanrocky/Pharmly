<?php

namespace Tests\Concerns;

/** Real, distinct pictures for the image tests (a different seed gives a picture with a different perceptual hash). */
trait MakesPictures
{
    protected function picture(int $seed, int $w = 800, int $h = 600, string $type = 'jpeg'): string
    {
        $img = imagecreatetruecolor($w, $h);
        mt_srand($seed);
        $cols = 12;
        $rows = 9;
        for ($y = 0; $y < $rows; $y++) {
            for ($x = 0; $x < $cols; $x++) {
                $c = imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
                imagefilledrectangle($img, intdiv($x * $w, $cols), intdiv($y * $h, $rows), intdiv(($x + 1) * $w, $cols), intdiv(($y + 1) * $h, $rows), $c);
            }
        }
        mt_srand();
        ob_start();
        $type === 'png' ? imagepng($img) : imagejpeg($img, null, 90);
        imagedestroy($img);

        return (string) ob_get_clean();
    }
}
