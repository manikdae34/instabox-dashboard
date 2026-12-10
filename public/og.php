<?php
declare(strict_types=1);

/**
 * Dynamic Open Graph image generator.
 * Renders a 1200×630 PNG with live server metrics, cached for 60s.
 * Public URL: /og.png
 */

require __DIR__ . '/lib/system.php';

$m = system_metrics();

$hostname  = $m['host']['hostname'];
$osName    = $m['os']['name'];
$kernel    = $m['host']['kernel'];
$phpVer    = $m['host']['php'];
$webSrv    = $m['host']['server'];
$upRaw     = $m['uptime']['seconds'];
$cpuCount  = $m['cpu']['count'];
$cpuModel  = $m['cpu']['model'];
$memTotal  = $m['memory']['total'];
$memUsed   = $m['memory']['used'];
$memPct    = $m['memory']['percent'];
$diskTotal = $m['disk']['total'];
$diskFree  = $m['disk']['free'];
$diskPct   = $m['disk']['percent'];
$proto     = $m['protocol']['scheme'];
$host      = $m['protocol']['host'];
$behindCf  = $m['protocol']['behind_cloudflare'];
$url       = $proto . '://' . $host . '/';

/* ============================================================
   Rendering
   ============================================================ */

$CACHE_DIR  = __DIR__ . '/cache';
$CACHE_FILE = $CACHE_DIR . '/og-' . md5(strtolower($host)) . '.png';
$TTL        = 60;

header('Content-Type: image/png');
header('Cache-Control: public, max-age=60, stale-while-revalidate=300');

$fresh = is_file($CACHE_FILE) && (time() - filemtime($CACHE_FILE) < $TTL);
$etag  = $fresh ? '"' . md5_file($CACHE_FILE) . '"' : null;

if ($fresh) {
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
}

if ($fresh) {
    readfile($CACHE_FILE);
    exit;
}

/* ---------- fonts ---------- */
$F = __DIR__ . '/assets/fonts/';
$fontBold  = is_file($F . 'Montserrat-Bold.ttf')     ? $F . 'Montserrat-Bold.ttf'     : '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
$fontSemi  = is_file($F . 'Montserrat-SemiBold.ttf') ? $F . 'Montserrat-SemiBold.ttf' : $fontBold;
$fontText  = is_file($F . 'OpenSans-Regular.ttf')    ? $F . 'OpenSans-Regular.ttf'    : '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
$fontTextS = is_file($F . 'OpenSans-SemiBold.ttf')   ? $F . 'OpenSans-SemiBold.ttf'   : $fontBold;

$W = 1200; $H = 630;
$img = imagecreatetruecolor($W, $H);
imagealphablending($img, true);
imagesavealpha($img, true);

$c = fn(int $r, int $g, int $b, int $a = 0) => imagecolorallocatealpha($img, $r, $g, $b, $a);

$white  = $c(255, 255, 255);
$bg     = $c(253, 253, 254);
$slate  = $c(47, 49, 58);
$body   = $c(81, 81, 81);
$muted  = $c(153, 155, 163);
$red    = $c(195, 51, 50);
$redHi  = $c(229, 26, 27);
$line   = $c(238, 239, 243);
$green  = $c(58, 181, 75);
$greenBg= $c(238, 248, 239);
$greenBd= $c(216, 236, 219);
$softRed= $c(195, 51, 50, 116);
$softRed2= $c(195, 51, 50, 122);

/* background */
imagefilledrectangle($img, 0, 0, $W, $H, $bg);
imagefilledellipse($img, 1120, -40, 520, 520, $c(229, 26, 27, 120));
imagefilledellipse($img, 1120, -40, 360, 360, $c(229, 26, 27, 122));
imagesetthickness($img, 2);
imageellipse($img, 1180, 140, 420, 420, $c(195, 51, 50, 120));
imageellipse($img, 1180, 140, 300, 300, $c(195, 51, 50, 123));
imagesetthickness($img, 1);
imagefilledellipse($img, 60, 700, 380, 380, $c(47, 49, 58, 124));

/* top accent bar (red gradient) */
for ($x = 0; $x < $W; $x++) {
    $t = $x / $W;
    $r = (int) (229 + (195 - 229) * $t);
    $g = (int) (26 + (51 - 26) * $t);
    $b = (int) (27 + (50 - 27) * $t);
    imageline($img, $x, 0, $x, 9, imagecolorallocate($img, $r, $g, $b));
}

/* ---------- text helpers ---------- */
$tw = function (float $size, string $font, string $text): float {
    $box = imagettfbbox($size, 0, $font, $text);
    return abs($box[2] - $box[0]);
};

$fit = function (string $text, float $size, string $font, float $maxW) use ($tw): string {
    if ($tw($size, $font, $text) <= $maxW) return $text;
    while (mb_strlen($text) > 1 && $tw($size, $font, $text . '...') > $maxW) {
        $text = mb_substr($text, 0, -1);
    }
    return rtrim($text) . '...';
};

$spaced = function (float $size, string $font, float $x, float $y, string $text, int $color, float $spacing) use ($img, $tw): float {
    $cx = $x;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        imagettftext($img, $size, 0, (int) round($cx), (int) round($y), $color, $font, $ch);
        $cx += $tw($size, $font, $ch) + $spacing;
    }
    return $cx - $x;
};

$rrect = function (float $x, float $y, float $w, float $h, float $r, int $color) use ($img): void {
    imagefilledrectangle($img, (int) $x + (int) $r, (int) $y, (int) ($x + $w - $r), (int) ($y + $h), $color);
    imagefilledrectangle($img, (int) $x, (int) $y + (int) $r, (int) ($x + $w), (int) ($y + $h - $r), $color);
    foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$cx2, $cy2]) {
        imagefilledellipse($img, (int) $cx2, (int) $cy2, (int) ($r * 2), (int) ($r * 2), $color);
    }
};

/* ---------- logo ---------- */
$logoX = 80; $logoY = 58; $logoD = 72;
imagefilledellipse($img, $logoX + (int) ($logoD / 2), $logoY + (int) ($logoD / 2), $logoD, $logoD, $red);
$rrect($logoX + 18, $logoY + 19, 36, 13, 3, $white);
$rrect($logoX + 18, $logoY + 40, 36, 13, 3, $white);
imagefilledellipse($img, $logoX + 26, $logoY + 25, 6, 6, $red);
imagefilledellipse($img, $logoX + 26, $logoY + 46, 6, 6, $red);

/* wordmark */
$wmX = 168; $wmY = 110;
imagettftext($img, 42, 0, (int) $wmX, (int) $wmY, $slate, $fontBold, 'insta');
$instaW = $tw(42, $fontBold, 'insta');
imagettftext($img, 42, 0, (int) ($wmX + $instaW), (int) $wmY, $red, $fontBold, 'box');

$spaced(14, $fontTextS, $wmX + 2, $wmY + 28, 'SERVER DASHBOARD', $muted, 3.4);

/* ---------- status pill (top right) ---------- */
$pillText = 'ONLINE';
$pillW = $tw(14, $fontTextS, $pillText) + 70;
$pillH = 34;
$pillX = $W - 80 - $pillW;
$pillY = 76;
$rrect($pillX, $pillY, $pillW, $pillH, 17, $greenBg);
imagesetthickness($img, 1);
imagearc($img, (int) ($pillX + 17), (int) ($pillY + 17), 34, 34, 90, 270, $greenBd);
imagearc($img, (int) ($pillX + $pillW - 17), (int) ($pillY + 17), 34, 34, 270, 90, $greenBd);
imagefilledrectangle($img, (int) $pillX + 17, (int) $pillY, (int) ($pillX + $pillW - 17), (int) ($pillY + $pillH), $greenBg);
imagefilledrectangle($img, (int) $pillX, (int) $pillY + 17, (int) ($pillX + $pillW), (int) ($pillY + $pillH - 17), $greenBg);
imageline($img, (int) $pillX + 17, (int) $pillY, (int) ($pillX + $pillW - 17), (int) $pillY, $greenBd);
imageline($img, (int) $pillX + 17, (int) ($pillY + $pillH), (int) ($pillX + $pillW - 17), (int) ($pillY + $pillH), $greenBd);
imageline($img, (int) $pillX, (int) $pillY + 17, (int) $pillX, (int) ($pillY + $pillH - 17), $greenBd);
imageline($img, (int) ($pillX + $pillW), (int) ($pillY + 17), (int) ($pillX + $pillW), (int) ($pillY + $pillH - 17), $greenBd);
$greenRing = $c(58, 181, 75, 100);
imagefilledellipse($img, (int) ($pillX + 22), (int) ($pillY + 17), 14, 14, $greenRing);
imagefilledellipse($img, (int) ($pillX + 22), (int) ($pillY + 17), 8, 8, $green);
imagettftext($img, 14, 0, (int) ($pillX + 38), (int) ($pillY + 23), $c(46, 125, 58), $fontTextS, $pillText);

/* ---------- headline ---------- */
$redBarW = 46;
imagefilledrectangle($img, 80, 196, 80 + $redBarW, 201, $red);

$name = $fit($hostname, 62, $fontBold, 960);
imagettftext($img, 62, 0, 80, 268, $slate, $fontBold, $name);

$subline = $osName . '  ·  ' . $webSrv . '  ·  PHP ' . $phpVer;
$subline = $fit($subline, 25, $fontText, 1040);
imagettftext($img, 25, 0, 82, 314, $c(122, 126, 138), $fontText, $subline);

/* divider */
imagefilledrectangle($img, 80, 356, 1120, 357, $line);

/* ---------- stats ---------- */
$stats = [
    ['UPTIME',  fmt_uptime($upRaw),                    'since last boot'],
    ['CPU',     $cpuCount . ' vCPU',                   $cpuModel],
    ['MEMORY',  fmt_bytes($memUsed),                    $memPct . '% of ' . fmt_bytes($memTotal, 1)],
    ['STORAGE', fmt_bytes($diskFree),                 'free · ' . (int) round($diskPct) . '% of ' . fmt_bytes($diskTotal, 1)],
];
$colX = [80, 350, 620, 890];
$colW = 240;

foreach ($stats as $i => [$label, $value, $note]) {
    $x = $colX[$i];
    $spaced(13, $fontTextS, $x, 400, $label, $muted, 2.2);
    $val = $fit($value, 34, $fontBold, $colW);
    imagettftext($img, 34, 0, $x, 452, $slate, $fontBold, $val);
    $note = $fit($note, 17, $fontText, $colW + 30);
    imagettftext($img, 17, 0, $x, 484, $muted, $fontText, $note);
}

/* thin progress bars for memory + storage */
$barY = 508;
foreach ([['MEMORY', $memPct, 1], ['STORAGE', $diskPct, 3]] as [$tag, $pct, $idx]) {
    $x = $colX[$idx];
    $rrect($x, $barY, $colW, 6, 3, $line);
    $fillW = max(6, (int) ($colW * min(100, $pct) / 100));
    $rrect($x, $barY, $fillW, 6, 3, $pct > 90 ? $redHi : ($pct > 75 ? $c(240, 165, 0) : $green));
}

/* ---------- footer ---------- */
imagefilledrectangle($img, 80, 556, 1120, 557, $line);

$urlShort = $fit($url, 19, $fontTextS, 720);
imagettftext($img, 19, 0, 80, 588, $c(90, 94, 106), $fontTextS, $urlShort);

$credit = 'Template by Md. Manik Sarker  ·  maniksarker.com';
imagettftext($img, 15, 0, 80, 615, $c(150, 152, 160), $fontText, $credit);

$rightLabel = strtoupper($proto) . '  ·  ' . ($behindCf ? 'Cloudflare Tunnel' : 'Direct origin');
$rw = $tw(17, $fontText, $rightLabel);
$rx = $W - 80 - $rw;
imagefilledellipse($img, (int) ($rx - 16), 580, 10, 10, $green);
imagettftext($img, 17, 0, (int) $rx, 588, $muted, $fontText, $rightLabel);

/* ---------- output ---------- */
ob_start();
imagepng($img, null, 6);
$png = ob_get_clean();
imagedestroy($img);

/* atomic cache write */
if (!is_dir($CACHE_DIR)) @mkdir($CACHE_DIR, 0775, true);
if (is_dir($CACHE_DIR) && is_writable($CACHE_DIR)) {
    $tmp = $CACHE_FILE . '.' . getmypid() . '.tmp';
    if (@file_put_contents($tmp, $png) !== false) {
        @rename($tmp, $CACHE_FILE);
    }
}

$final = is_file($CACHE_FILE) ? $etag = '"' . md5($png) . '"' : null;
if ($final) header('ETag: ' . $final);
header('Content-Length: ' . strlen($png));
echo $png;
