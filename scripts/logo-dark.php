<?php

/**
 * Makes public/images/logos/emblem/mark-dark.webp from mark.webp (owner 2026-12-23): the logo's deep green becomes the
 * site's dark-mode green (#34c08e) with its shading kept; gold is untouched. Run again if mark.webp changes:
 *   php scripts/logo-dark.php
 */
$dir = dirname(__DIR__).'/public/images/logos/emblem';
$im = imagecreatefromwebp("$dir/mark.webp");
imagepalettetotruecolor($im);
imagealphablending($im, false);
imagesavealpha($im, true);

for ($y = 0; $y < imagesy($im); $y++) {
    for ($x = 0; $x < imagesx($im); $x++) {
        $c = imagecolorat($im, $x, $y);
        [$a, $r, $g, $b] = [($c >> 24) & 127, ($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
        if ($a === 127) {
            continue;
        }
        // How green the pixel is: 0 on gold (red > green), 1 on the logo's green, in between on a shared edge.
        $w = max(0, min(1, (($g - $r) / max($g, 1) + 0.05) / 0.45));
        if ($w <= 0) {
            continue;
        }
        // The logo's green runs from about 45 (shade) to 125 (light); keep that as 0.82–1.15 of the new green.
        $k = 0.82 + 0.33 * max(0, min(1, ($g - 45) / 80));
        $mix = fn (int $old, int $new): int => (int) round($old + ($new * $k - $old) * $w);
        imagesetpixel($im, $x, $y, ($a << 24) | (min(255, $mix($r, 0x34)) << 16) | (min(255, $mix($g, 0xC0)) << 8) | min(255, $mix($b, 0x8E)));
    }
}
imagewebp($im, "$dir/mark-dark.webp", 88);
