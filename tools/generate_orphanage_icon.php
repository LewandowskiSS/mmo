<?php

/**
 * Генератор пиксельной иконки Приюта (public/img/misc/orphanage.png).
 *
 * Рисует мешочек помощи с монетой и сердечком (RGB → RGBA с прозрачным фоном),
 * затем упаковывает до 512×512 методом content-blind alpha bounding box +
 * отступ 4% + imagecopyresampled — тот же стиль, что у остальных
 * /img/misc/*.png и /img/consumables/*.png.
 *
 * Запуск: E:\OSPanel\modules\PHP-8.4\php.exe tools/generate_orphanage_icon.php
 */

const ORPH_S = 16;      // размер «пикселя» (ячейка сетки)
const ORPH_W = 18;      // ширина спрайта в ячейках
const ORPH_H = 18;      // высота спрайта в ячейках
const ORPH_OUT = 512;   // итоговый размер файла

function orph_hex(string $hex, int $alpha = 0): array
{
    $hex = ltrim($hex, '#');
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];

    return [$r, $g, $b, $alpha];
}

/**
 * Карта спрайта: 18 строк по 18 символов.
 * '.' — прозрачный, 'O' — контур, 'H' — светлый холст, 'h' — тёмный холст,
 * 'G' — горловина верёвки, 'C' — монета, 'D' — тень монеты,
 * 'K' — красное сердце, 'k' — блик сердца.
 */
function orph_map(): array
{
    return [
        '.....OOOOOOO.....',
        '....OGGGGGGGO....',
        '....OGOhhhOGO....',
        '...OOGOhhhOGOO...',
        '..OHOGOhhhOGOHO..',
        '..OHOOGGGGGGOOHO.',
        '..OHHOGGGGGGOHHO.',
        '..OHHHHHHHHHHHHO.',
        '..OHHKKKKKKKKHHO.',
        '..OHHKKkkKKKKHHO.',
        '..OHHKKkkKKKKHHO.',
        '..OHHHHHHHHHHHHO.',
        '..OHHCCCCCCCCHHO.',
        '..OHHCDDDDDDCHHO.',
        '..OhhhCCCCCCCHHO.',
        '..Ohhhhhhhhhhhho.',
        '..OOOOOOOOOOOOOO.',
        '.................',
    ];
}

function orph_color(string $ch): ?array
{
    return match ($ch) {
        'O' => orph_hex('#3b2417'),
        'H' => orph_hex('#d9a35a'),
        'h' => orph_hex('#b47a35'),
        'G' => orph_hex('#8a5a2b'),
        'C' => orph_hex('#ffd84d'),
        'D' => orph_hex('#c79a1e'),
        'K' => orph_hex('#e2453c'),
        'k' => orph_hex('#ff9a8f'),
        'S' => orph_hex('#4a3220'),
        default => null,
    };
}

function orph_build(): \GdImage
{
    $w = ORPH_W * ORPH_S;
    $h = ORPH_H * ORPH_S;
    $img = imagecreatetruecolor($w, $h);
    imagesavealpha($img, true);
    imagealphablending($img, false);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagealphablending($img, true);

    $map = orph_map();
    foreach ($map as $y => $row) {
        $row = substr(str_pad($row, ORPH_W, '.'), 0, ORPH_W);
        for ($x = 0; $x < ORPH_W; $x++) {
            $rgba = orph_color($row[$x]);
            if ($rgba === null) {
                continue;
            }
            [$r, $g, $b, $a] = $rgba;
            $c = imagecolorallocatealpha($img, $r, $g, $b, $a);
            imagefilledrectangle($img, $x * ORPH_S, $y * ORPH_S, ($x + 1) * ORPH_S - 1, ($y + 1) * ORPH_S - 1, $c);
        }
    }

    return $img;
}

/** Обрезка по прозрачным краям и вписывание в квадрат 512×512 с отступом 4%. */
function orph_pack(\GdImage $src): \GdImage
{
    $w = imagesx($src);
    $h = imagesy($src);
    $minX = $w;
    $minY = $h;
    $maxX = 0;
    $maxY = 0;

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $alpha = (imagecolorat($src, $x, $y) >> 24) & 0x7F;
            if ($alpha < 120) {
                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
            }
        }
    }

    if ($maxX <= $minX || $maxY <= $minY) {
        return $src;
    }

    $sw = $maxX - $minX + 1;
    $sh = $maxY - $minY + 1;
    $side = max($sw, $sh);
    $pad = (int) round($side * 0.08);
    $canvasSide = $side + $pad * 2;

    $canvas = imagecreatetruecolor($canvasSide, $canvasSide);
    imagesavealpha($canvas, true);
    imagealphablending($canvas, false);
    imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
    imagealphablending($canvas, true);

    $dx = (int) round(($canvasSide - $sw) / 2);
    $dy = (int) round(($canvasSide - $sh) / 2);
    imagecopy($canvas, $src, $dx, $dy, $minX, $minY, $sw, $sh);

    $out = imagecreatetruecolor(ORPH_OUT, ORPH_OUT);
    imagesavealpha($out, true);
    imagealphablending($out, false);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagealphablending($out, true);
    imagecopyresampled($out, $canvas, 0, 0, 0, 0, ORPH_OUT, ORPH_OUT, $canvasSide, $canvasSide);

    return $out;
}

function orph_main(array $argv): void
{
    $root = dirname(__DIR__);
    $target = $root . '/public/img/misc/orphanage.png';

    $sprite = orph_build();
    $icon = orph_pack($sprite);

    if (! is_dir(dirname($target))) {
        mkdir(dirname($target), 0775, true);
    }

    imagepng($icon, $target, 9);
    imagedestroy($sprite);
    imagedestroy($icon);

    echo 'Saved ' . $target . ' (' . filesize($target) . " bytes)\n";
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && basename($argv[0]) === basename(__FILE__)) {
    orph_main($argv);
}
