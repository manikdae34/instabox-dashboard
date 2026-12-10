<?php
declare(strict_types=1);
/**
 * Generates PWA icons from the instabox brand mark.
 * Run once: php make-icons.php /var/www/serverinfo/assets/icons
 */

$out = $argv[1] ?? __DIR__ . '/icons';
if (!is_dir($out) && !mkdir($out, 0775, true)) {
    fwrite(STDERR, "Cannot create $out\n");
    exit(1);
}

/**
 * @param int $size
 * @param float $title text/crop factor: 1.0 = full bleed glyph, 0.72 = maskable safe zone
 * @param bool $rounded not used (OS masks), kept for clarity
 */
function makeIcon(int $size, float $scale, string $path): void
{
    $img = imagecreatetruecolor($size, $size);
    imagealphablending($img, true);
    imagesavealpha($img, true);

    /* diagonal gradient #e51a1b -> #c33332 */
    $r1 = 229; $g1 = 26;  $b1 = 27;
    $r2 = 195; $g2 = 51;  $b2 = 50;
    for ($y = 0; $y < $size; $y++) {
        $t = $y / max(1, $size - 1);
        $col = imagecolorallocate(
            $img,
            (int) round($r1 + ($r2 - $r1) * $t),
            (int) round($g1 + ($g2 - $g1) * $t),
            (int) round($b1 + ($b2 - $b1) * $t)
        );
        imageline($img, 0, $y, $size, $y, $col);
    }

    /* soft light bloom top-left (layered for a smooth falloff) */
    $steps = [
        [0.95, 126],
        [0.78, 124],
        [0.60, 122],
        [0.42, 120],
    ];
    foreach ($steps as [$factor, $alpha]) {
        $c = imagecolorallocatealpha($img, 255, 255, 255, $alpha);
        $d = (int) ($size * $factor);
        imagefilledellipse($img, (int) ($size * 0.16), (int) ($size * 0.08), $d, $d, $c);
    }

    $white = imagecolorallocate($img, 255, 255, 255);
    $red   = imagecolorallocate($img, 195, 51, 50);

    $rrect = function (float $x, float $y, float $w, float $h, float $r, int $c) use ($img): void {
        imagefilledrectangle($img, (int) $x + (int) $r, (int) $y, (int) ($x + $w - $r), (int) ($y + $h), $c);
        imagefilledrectangle($img, (int) $x, (int) $y + (int) $r, (int) ($x + $w), (int) ($y + $h - $r), $c);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, (int) $cx, (int) $cy, (int) ($r * 2), (int) ($r * 2), $c);
        }
    };

    /* glyph geometry relative to a 100-unit box, then scaled */
    $unit = $size * $scale / 100;
    $gw = 46 * $unit;
    $gh = 17 * $unit;
    $gx = ($size - $gw) / 2;
    $gy = ($size - (2 * $gh + 8 * $unit)) / 2;
    $rad = 5 * $unit;

    $rrect($gx, $gy, $gw, $gh, $rad, $white);
    $rrect($gx, $gy + $gh + 8 * $unit, $gw, $gh, $rad, $white);

    $dotR = 3.4 * $unit;
    $dotX = $gx + 12 * $unit;
    imagefilledellipse($img, (int) $dotX, (int) ($gy + $gh / 2), (int) ($dotR * 2), (int) ($dotR * 2), $red);
    imagefilledellipse($img, (int) $dotX, (int) ($gy + $gh * 1.5 + 8 * $unit), (int) ($dotR * 2), (int) ($dotR * 2), $red);

    imagepng($img, $path, 9);
    imagedestroy($img);
    printf("%-34s %dx%d  %s\n", basename($path), $size, $size, number_format(filesize($path)) . ' B');
}

makeIcon(192, 1.00, "$out/icon-192.png");
makeIcon(512, 1.00, "$out/icon-512.png");
makeIcon(512, 0.72, "$out/icon-maskable-512.png");
makeIcon(180, 0.92, "$out/apple-touch-icon.png");
makeIcon(32,  1.00, "$out/favicon-32.png");
makeIcon(16,  1.05, "$out/favicon-16.png");
