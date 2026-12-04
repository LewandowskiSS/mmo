<?php
/**
 * Процедурная генерация пяти оригинальных фонов профиля (1600x900 PNG).
 *
 * Сюжеты составлены под лор игры (разломы, биомы, северные мосты, базальт).
 * Каждый кадр рисуется полностью кодом (PHP GD, попиксельно): без внешних
 * изображений, без водяных знаков и чужих композиций.
 *
 * Запуск: E:\OSPanel\modules\PHP-8.4\php.exe tools/generate_bg.php [code]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

const W = 1600;
const H = 900;

final class Bg
{
    /** @var \GdImage */
    public $im;

    /** @var array<int,array{0:int,1:int,2:int}> */
    private array $palette = [];

    /** @var array<int,int> кэш цвета */
    private array $cache = [];

    private \Random\Randomizer $rng;

    public function __construct(string $seed)
    {
        $this->im  = imagecreatetruecolor(W, H);
        $this->rng = new \Random\Randomizer(new \Random\Engine\Mt19937(crc32($seed)));
    }

    public function rand(int $min, int $max): int
    {
        return $this->rng->getInt($min, max($min, $max));
    }

    public function chance(float $p): bool
    {
        return (mt_rand() / mt_getrandmax()) < $p;
    }

    /** @param array<int,array{0:int,1:int,2:int}> $stops [[pos0..1,r,g,b], ...] */
    public function palette(array $stops): void
    {
        $this->palette = $stops;
        $this->cache   = [];
    }

    public function color(float $t): int
    {
        $t = max(0.0, min(1.0, $t));
        $key = (int) round($t * 511);
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $prev = $this->palette[0];
        $next = $this->palette[count($this->palette) - 1];
        foreach ($this->palette as $i => $stop) {
            if ($stop[0] <= $t) {
                $prev = $stop;
                $next = $this->palette[$i + 1] ?? $stop;
            } else {
                break;
            }
        }
        $span = max(0.0001, $next[0] - $prev[0]);
        $k    = max(0.0, min(1.0, ($t - $prev[0]) / $span));
        // освещение средних тонов (0..1): даёт «объём» даже без моделей
        $light = $prev[4] ?? 0;
        $light += (($next[4] ?? 0) - $light) * $k;
        $col = imagecolorallocate(
            $this->im,
            (int) round($prev[1] + ($next[1] - $prev[1]) * $k + $light),
            (int) round($prev[2] + ($next[2] - $prev[2]) * $k + $light),
            (int) round($prev[3] + ($next[3] - $prev[3]) * $k + $light)
        );
        $this->cache[$key] = $col;

        return $col;
    }

    private function rgb(int $r, int $g, int $b): int
    {
        return imagecolorallocate($this->im, max(0, min(255, $r)), max(0, min(255, $g)), max(0, min(255, $b)));
    }

    /** Попиксельная отрисовка неба в вертикального градиента. */
    public function sky(array $stops): void
    {
        $this->palette($stops);
        for ($y = 0; $y < H; $y++) {
            $col = $this->color($y / (H - 1));
            imageline($this->im, 0, $y, W - 1, $y, $col);
        }
    }

    /**
     * Аддитивное радиальное свечение поверх кадра.
     * $fx/$fy — координаты 0..1, $radius — пиксели.
     */
    public function glow(float $fx, float $fy, int $radius, array $rgb, float $strength): void
    {
        $cx = (int) round($fx * W);
        $cy = (int) round($fy * H);
        $x0 = max(0, $cx - $radius);
        $x1 = min(W - 1, $cx + $radius);
        $y0 = max(0, $cy - $radius);
        $y1 = min(H - 1, $cy + $radius);
        if ($x1 <= $x0 || $y1 <= $y0) {
            return;
        }

        $area = imagecrop($this->im, ['x' => $x0, 'y' => $y0, 'width' => $x1 - $x0 + 1, 'height' => $y1 - $y0 + 1]);
        if ($area === false) {
            return;
        }

        $r2  = $radius * $radius;
        $out = imagecreatetruecolor($x1 - $x0 + 1, $y1 - $y0 + 1);
        for ($y = $y0; $y <= $y1; $y++) {
            $dy  = $y - $cy;
            $row = $y - $y0;
            for ($x = $x0; $x <= $x1; $x++) {
                $dx  = $x - $cx;
                $d2  = $dx * $dx + $dy * $dy;
                $src = imagecolorat($area, $x - $x0, $row);
                if ($d2 > $r2) {
                    imagesetpixel($out, $x - $x0, $row, $src);
                    continue;
                }
                $f    = 1.0 - sqrt($d2) / $radius;
                $f    = $f * $f * $strength;
                $a    = ($src >> 24) & 0x7F;
                $r    = ($src >> 16) & 0xFF;
                $g    = ($src >> 8) & 0xFF;
                $b    = $src & 0xFF;
                $r    = min(255, (int) ($r + ($rgb[0] - $r) * $f));
                $g    = min(255, (int) ($g + ($rgb[1] - $g) * $f));
                $b    = min(255, (int) ($b + ($rgb[2] - $b) * $f));
                imagesetpixel($out, $x - $x0, $row, ($a << 24) | ($r << 16) | ($g << 8) | $b);
            }
        }
        imagecopy($this->im, $out, $x0, $y0, 0, 0, imagesx($out), imagesy($out));
        imagedestroy($out);
        imagedestroy($area);
    }

    /** Полигон по точкам 0..1 с заливкой цветом. */
    public function poly(array $points, int $color): void
    {
        $flat = [];
        foreach ($points as [$x, $y]) {
            $flat[] = (int) round($x * W);
            $flat[] = (int) round($y * H);
        }
        if (count($flat) >= 6) {
            imagefilledpolygon($this->im, $flat, $color);
        }
    }

    /** Закруглённая линия (толщина $w). */
    public function line(float $x1, float $y1, float $x2, float $y2, int $w, int $color): void
    {
        imagesetthickness($this->im, $w);
        imageline(
            $this->im,
            (int) round($x1 * W), (int) round($y1 * H),
            (int) round($x2 * W), (int) round($y2 * H),
            $color
        );
        imagesetthickness($this->im, 1);
    }

    /** Зерно/атмосферная пыль. */
    public function dust(int $count, int $radius, float $alpha, float $yMax = 1.0): void
    {
        $max = 0x7F;
        $a   = (int) round($max * (1 - $alpha));
        for ($i = 0; $i < $count; $i++) {
            $x = $this->rand(0, W - 1);
            $y = $this->rand(0, (int) (H * $yMax));
            $c = imagecolorallocatealpha($this->im, 255, 255, 255, $a);
            imagefilledellipse($this->im, $x, $y, $radius * 2, $radius * 2, $c);
        }
    }

    /**
     * Общая ступень «пиксель-арт»: каждый логический пиксель — блок $s x $s,
     * с лёгким дизерингом, как в 16-битных RPG-фонах.
     */
    public function pixels(int $s, callable $shade): void
    {
        for ($py = 0; $py < H; $py += $s) {
            for ($px = 0; $px < W; $px += $s) {
                $c = $shade(($px + $s / 2) / W, ($py + $s / 2) / H);
                if ($c !== null) {
                    imagefilledrectangle($this->im, $px, $py, min(W - 1, $px + $s - 1), min(H - 1, $py + $s - 1), $c);
                }
            }
        }
    }

    public function save(string $path): void
    {
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        imagepng($this->im, $path, 7);
        imagedestroy($this->im);
    }
}

// ---------------------------------------------------------------------------
// Общие помощники генераторов
// ---------------------------------------------------------------------------

/** Плазма-шум 0..1 (сглаженные синусы) для неба/облаков. */
function plasma(float $x, float $y, array $waves): float
{
    $v = 0.0;
    $total = 0.0;
    foreach ($waves as $w) {
        $total += $w['amp'];
        $v += $w['amp'] * sin($w['fx'] * $x + $w['fy'] * $y + $w['phase']);
    }

    return 0.5 + 0.5 * ($total > 0 ? $v / $total : 0.0);
}

/** Прямоугольник-плашка. */
function rectAt($im, int $x, int $y, int $w, int $h, int $color): void
{
    imagefilledrectangle($im, $x, $y, $x + $w - 1, $y + $h - 1, $color);
}

/**
 * Звёздное поле в верхней части кадра (шапка неба).
 * $palette — набор [r,g,b], из которого берётся оттенок звезды.
 */
function stars(Bg $b, int $count, float $yMax, array $palette, int $maxSize = 2): void
{
    $im = $b->im;
    for ($i = 0; $i < $count; $i++) {
        $x  = $b->rand(0, W);
        $y  = $b->rand(0, (int) (H * $yMax));
        $sh = $palette[$b->rand(0, count($palette) - 1)];
        $col = imagecolorallocate($im, $sh[0], $sh[1], $sh[2]);
        if ($maxSize > 1 && $b->chance(0.2)) {
            imagesetpixel($im, $x, $y, $col);
            imagesetpixel($im, min(W - 1, $x + 1), $y, $col);
            imagesetpixel($im, $x, min(H - 1, $y + 1), $col);
        } else {
            imagesetpixel($im, $x, $y, $col);
        }
    }
}

/**
 * Полоса перистого тумана (для панорамных полотен).
 * $y — базовая линия, $amp — высота волны, $thick — толщина кисти (px).
 */
function mistBand(Bg $b, float $y, float $amp, int $thick, int $rgbR, int $rgbG, int $rgbB, float $alpha, int $count = 110): void
{
    $im = $b->im;
    $a  = (int) round(0x7F * (1 - $alpha));
    $c  = imagecolorallocatealpha($im, $rgbR, $rgbG, $rgbB, $a);
    $f1 = 0.008 + (mt_rand() / mt_getrandmax()) * 0.006;
    $f2 = 0.021 + (mt_rand() / mt_getrandmax()) * 0.010;
    for ($i = 0; $i < $count; $i++) {
        $x    = $b->rand(0, W);
        $wave = sin($x * $f1 + $i * 0.7) * 0.6 + sin($x * $f2 + $i) * 0.4;
        $yy   = (int) round($y * H + $wave * $amp);
        $w    = $b->rand(140, 520);
        imagefilledellipse($im, $x, $yy, $w, $thick, $c);
    }
}

function smoothstep(float $a, float $b, float $x): float
{
    $t = max(0.0, min(1.0, ($x - $a) / max(0.0001, $b - $a)));

    return $t * $t * (3 - 2 * $t);
}

/**
 * Плотный светящийся туман/облачный слой: много мягких пятен, сгруппированных
 * вокруг заданных центров, чтобы получить панорамное марево без «полос».
 */
function softClouds(Bg $b, array $clusters, int $puffs, array $rgb, int $alpha, array $sizeRange): void
{
    $im = $b->im;
    $c  = imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], $alpha);
    foreach ($clusters as [$cx, $cy, $spread]) {
        for ($i = 0; $i < $puffs; $i++) {
            $ox = ($b->rand(-1000, 1000) / 1000) * $spread;
            $oy = ($b->rand(-1000, 1000) / 1000) * $spread * 0.28;
            $w  = $b->rand($sizeRange[0], $sizeRange[1]);
            imagefilledellipse(
                $im,
                (int) round(($cx + $ox) * W),
                (int) round(($cy + $oy) * H),
                $w,
                (int) ($w * 0.42),
                $c
            );
        }
    }
}

// ---------------------------------------------------------------------------
// 1. exotic_astral_rift — «Астральный разлом» (панорамное полотно)
// ---------------------------------------------------------------------------
function bgAstralRift(): void
{
    $b  = new Bg('astral-rift-v1');
    $im = $b->im;

    // Небо: грозовая сине-фиолетовая высь с бирюзовым свечением разлома
    $b->sky([
        [0.00, 8, 10, 30, 0],
        [0.22, 18, 22, 58, 0],
        [0.40, 32, 40, 96, 2],
        [0.50, 40, 78, 118, 4],
        [0.58, 34, 104, 128, 2],
        [0.70, 46, 44, 116, 0],
        [0.84, 30, 24, 78, 0],
        [1.00, 12, 10, 34, 0],
    ]);

    stars($b, 900, 0.55, [[220, 240, 255], [170, 230, 255], [200, 190, 255], [255, 255, 255]]);

    // Разлом: светящаяся жила от горизонта до неба
    $b->glow(0.50, 0.50, 520, [40, 150, 180], 0.16);
    $b->glow(0.47, 0.47, 240, [60, 200, 210], 0.26);
    $b->glow(0.53, 0.53, 240, [60, 200, 210], 0.26);
    $b->glow(0.50, 0.50, 120, [190, 250, 255], 0.40);

    // Бирюзовые и фиолетовые туманные рукава над бездной (без сплошных полос)
    softClouds($b, [[0.10, 0.44, 0.12], [0.62, 0.50, 0.16], [0.90, 0.40, 0.10]], 90, [64, 196, 206], 104, [220, 520]);
    softClouds($b, [[0.30, 0.38, 0.14], [0.78, 0.62, 0.14]], 70, [120, 92, 220], 108, [260, 560]);
    softClouds($b, [[0.50, 0.52, 0.22]], 90, [40, 132, 178], 96, [300, 620]);

    // Дрейфующие светящиеся руны на каменных табличках
    $runes = [[0.12, 0.30], [0.22, 0.18], [0.79, 0.22], [0.88, 0.33], [0.68, 0.42], [0.31, 0.44]];
    foreach ($runes as $i => [$rx, $ry]) {
        $cx = (int) round($rx * W);
        $cy = (int) round($ry * H);
        imagefilledellipse($im, $cx, $cy, 58, 70, imagecolorallocate($im, 34, 28, 48));
        imagefilledellipse($im, $cx - 8, $cy - 10, 34, 42, imagecolorallocate($im, 56, 46, 74));
        $gl = imagecolorallocate($im, $i % 2 ? 120 : 190, $i % 2 ? 240 : 150, $i % 2 ? 225 : 250);
        imagesetthickness($im, 4);
        imageline($im, $cx, $cy - 16, $cx, $cy + 16, $gl);
        imageline($im, $cx - 12, $cy - 6, $cx, $cy + 8, $gl);
        imageline($im, $cx + 12, $cy - 6, $cx, $cy + 8, $gl);
        imagesetthickness($im, 1);
        $b->glow($rx, $ry, 90, $i % 2 ? [80, 220, 210] : [150, 120, 240], 0.20);
    }

    astralBoulders($b);

    $b->save(dirname(__DIR__) . '/public/img/bg/exotic_astral_rift.png');
}

/** Осколок обсидианового острова: рваный конус вниз, верхняя плоскость и световая кромка. */
function astralIsland(Bg $b, float $x, float $y, float $w, float $h, float $tone): void
{
    $im = $b->im;

    // рваная кромка нижней стороны: несколько вершин разной глубины
    $rim = [];
    $segments = 7;
    for ($i = 0; $i <= $segments; $i++) {
        $t   = $i / $segments;
        $px  = $x - $w / 2 + $w * $t;
        $dep = $h * (0.45 + 0.55 * sin($t * M_PI)) * (0.6 + $b->rand(0, 60) / 100);
        $rim[] = [$px, $y + $dep];
    }

    $body = [[$x - $w / 2, $y], [$x + $w / 2, $y]];
    foreach ($rim as [$px, $py]) {
        $body[] = [$px, $py];
    }
    $b->poly($body, imagecolorallocate($im, (int) (12 + 24 * $tone), (int) (10 + 16 * $tone), (int) (22 + 28 * $tone)));

    // тёмная дальняя грань для объёма
    $shade = [[$x, $y + 4]];
    foreach ($rim as [$px, $py]) {
        if ($px >= $x) {
            $shade[] = [$px, $py * 0.985];
        }
    }
    if (count($shade) >= 3) {
        $b->poly($shade, imagecolorallocate($im, (int) (6 + 12 * $tone), (int) (6 + 10 * $tone), (int) (14 + 18 * $tone)));
    }

    // верхняя плоскость с неровным срезом
    $b->poly([
        [$x - $w / 2, $y],
        [$x - $w * 0.28, $y - $h * 0.12],
        [$x + $w * 0.06, $y - $h * 0.17],
        [$x + $w * 0.40, $y - $h * 0.09],
        [$x + $w / 2, $y],
        [$x + $w * 0.18, $y + $h * 0.03],
        [$x - $w * 0.24, $y + $h * 0.03],
    ], imagecolorallocate($im, (int) (28 + 40 * $tone), (int) (24 + 32 * $tone), (int) (42 + 36 * $tone)));

    // треснувший камень на поверхности
    foreach ([[-0.22, -0.04], [0.12, 0.07], [0.30, -0.06]] as [$dx, $dy]) {
        rectAt($im, (int) (($x + $dx * $w) * W), (int) (($y + $dy * $h) * H), max(6, (int) ($w * W * 0.14)), 6,
            imagecolorallocate($im, (int) (20 + 20 * $tone), (int) (18 + 18 * $tone), (int) (32 + 24 * $tone)));
    }

    // бирюзовая подсветка снизу — свет бездны отражается от кромок
    $b->line($x - $w / 2, $y, $x - $w * 0.26, $y + $h * 0.42, 3, imagecolorallocate($im, 44, 136, 156));
    $b->line($x + $w / 2, $y, $x + $w * 0.22, $y + $h * 0.40, 3, imagecolorallocate($im, 34, 116, 140));
    $b->line($x + $w * 0.22, $y + $h * 0.40, $x + $w * 0.40, $y + $h * 0.55, 2, imagecolorallocate($im, 28, 96, 122));
}

/** Обсидиановые осколки и астральная бездна (второй слой разлома). */
function astralBoulders(Bg $b): void
{
    $im = $b->im;
    $islands = [
        [0.13, 0.72, 0.17, 0.17, 0.60],
        [0.30, 0.63, 0.12, 0.13, 0.50],
        [0.68, 0.62, 0.13, 0.13, 0.48],
        [0.86, 0.70, 0.17, 0.17, 0.44],
        [0.50, 0.885, 0.36, 0.20, 0.28],
        [0.50, 1.045, 0.52, 0.30, 0.16],
    ];
    foreach ($islands as [$x, $y, $w, $h, $tone]) {
        astralIsland($b, $x, $y, $w, $h, $tone);
        for ($k = 0; $k < 4; $k++) {
            $fx = $x + ($b->rand(-100, 100) / 100) * $w * 0.3;
            $fy = $y + ($b->rand(10, 60) / 100) * $h;
            $b->glow($fx, $fy, 20, [90, 220, 220], 0.22);
        }
    }

    // Каменная арка-портал на ближнем острове + луч звёздного света
    $cx    = (int) round(0.495 * W);
    $baseY = (int) round(0.865 * H);
    $top   = (int) round(0.565 * H);
    $stone = imagecolorallocate($im, 34, 30, 50);
    $lit   = imagecolorallocate($im, 62, 56, 88);
    $half  = (int) (0.115 * W);

    // столпы с расширяющимся основанием
    foreach ([-1, 1] as $side) {
        $x0 = $cx + $side * $half;
        imagefilledpolygon($im, [
            $x0 - $side * 26, $baseY,
            $x0 + $side * 34, $baseY,
            $x0 + $side * 22, $top + 40,
            $x0 - $side * 20, $top + 40,
        ], 4, $stone);
        imagefilledpolygon($im, [
            $x0 - $side * 26, $baseY,
            $x0 - $side * 4, $baseY,
            $x0 - $side * 2, $top + 40,
            $x0 - $side * 20, $top + 40,
        ], 4, $lit);
        // выщербленные блоки
        for ($yy = $top + 52; $yy < $baseY - 10; $yy += 34) {
            rectAt($im, min($x0 - 20, $x0 + 22), $yy, 42, 2, imagecolorallocate($im, 16, 14, 26));
        }
    }

    // полукруглая арка (сегменты с зазором)
    for ($ang = 180; $ang < 358; $ang += 11) {
        $a1 = deg2rad($ang);
        $a2 = deg2rad($ang + 8);
        $r1 = $half + 34;
        $r2 = $half - 18;
        $pts = [
            $cx + cos($a1) * $r1, $top + 44 + sin($a1) * 0.72 * $r1,
            $cx + cos($a2) * $r1, $top + 44 + sin($a2) * 0.72 * $r1,
            $cx + cos($a2) * $r2, $top + 44 + sin($a2) * 0.72 * $r2,
            $cx + cos($a1) * $r2, $top + 44 + sin($a1) * 0.72 * $r2,
        ];
        imagefilledpolygon($im, array_map('intval', $pts), 4, $ang % 22 === 0 ? $lit : $stone);
    }

    // проём портала: тёмный вихрь и свет
    imagefilledellipse($im, $cx, $top + 120, $half * 2 - 40, 250, imagecolorallocate($im, 18, 14, 34));
    imagefilledellipse($im, $cx, $top + 120, $half * 2 - 90, 200, imagecolorallocate($im, 96, 226, 232));
    imagefilledellipse($im, $cx, $top + 115, $half * 2 - 170, 130, imagecolorallocate($im, 226, 255, 255));

    // луч звёздного света в небо (двумя слоями)
    imagefilledpolygon($im, [$cx - 52, $top + 40, $cx + 52, $top + 40, $cx + 190, 0, $cx - 190, 0], 4,
        imagecolorallocatealpha($im, 120, 230, 244, 116));
    imagefilledpolygon($im, [$cx - 22, $top + 40, $cx + 22, $top + 40, $cx + 74, 0, $cx - 74, 0], 4,
        imagecolorallocatealpha($im, 210, 252, 255, 104));
    $b->glow($cx / W, ($top + 110) / H, 420, [96, 232, 240], 0.26);
    $b->glow($cx / W, 0.30, 300, [140, 226, 244], 0.12);

    // Парящие каменные ступени, связывающие острова
    $steps = [
        [0.255, 0.800], [0.330, 0.770], [0.395, 0.795], [0.610, 0.792], [0.675, 0.768], [0.745, 0.800],
    ];
    foreach ($steps as $i => [$sx, $sy]) {
        $sw = 46 + ($i % 3) * 8;
        imagefilledpolygon($im, [
            (int) ($sx * W) - $sw, (int) ($sy * H),
            (int) ($sx * W) + $sw, (int) ($sy * H) - 6,
            (int) ($sx * W) + $sw - 8, (int) ($sy * H) + 20,
            (int) ($sx * W) - $sw + 6, (int) ($sy * H) + 18,
        ], 4, imagecolorallocate($im, 38, 34, 56));
        $b->line($sx - $sw / W, $sy + 0.018, $sx + $sw / W, $sy + 0.012, 2, imagecolorallocate($im, 74, 170, 186));
    }

    // осколки и пыль
    for ($i = 0; $i < 80; $i++) {
        $x = $b->rand(0, W);
        $y = $b->rand((int) (H * 0.30), H);
        $sz = $b->rand(4, 10);
        imagefilledpolygon($im, [$x, $y, $x + $sz, $y + 3, $x + 2, $y + $sz + 3], 3,
            imagecolorallocate($im, 62, 54, 84));
    }
    $b->dust(300, 1, 0.20, 0.75);
    mistBand($b, 0.92, 10, 40, 52, 60, 110, 0.10, 60);
}

// ---------------------------------------------------------------------------
// 3. dunes_ash — «Пепельные дюны» (16-бит пиксель-арт)
// ---------------------------------------------------------------------------
function bgDunesAsh(): void
{
    $b  = new Bg('dunes-ash-v1');
    $im = $b->im;
    $s  = 4;

    $ridgeAt = static function (float $x): float {
        $y = 0.60;
        $y += sin($x * 3.1 + 0.6) * 0.030;
        $y += sin($x * 7.7 + 2.1) * 0.010;
        $y -= smoothstep(0.55, 0.95, $x) * 0.17;

        return $y;
    };

    $sand = [
        [66, 30, 44], [104, 44, 58], [146, 62, 62], [186, 88, 64],
        [216, 122, 76], [238, 160, 98], [250, 198, 130],
    ];
    $sky = [
        [14, 12, 40], [28, 22, 58], [52, 36, 78], [86, 52, 92],
        [126, 68, 92], [170, 96, 92], [208, 132, 96],
    ];

    $b->pixels($s, static function (float $x, float $y) use ($b, $im, $ridgeAt, $sand, $sky): int {
        $ridge = $ridgeAt($x);

        if ($y >= $ridge) {
            // песок: нижние склоны темнее, плюс полосы дюнных гребней
            $d = ($y - $ridge) / 0.40;
            $tone = 0.78 - $d * 0.62;
            $tone += sin(($y - $ridge) * 120 + sin($x * 13) * 2.0) * 0.045;
            $tone += sin($x * 21 + 1.2) * 0.035;
            $tone += $b->chance(0.5) ? 0.018 : -0.018;
            $idx = max(0, min(count($sand) - 1, (int) round($tone * (count($sand) - 1))));

            return imagecolorallocate($im, ...$sand[$idx]);
        }

        $t = $y / max(0.02, $ridge);
        $idx = max(0, min(count($sky) - 1, (int) round($t * (count($sky) - 1))));

        return imagecolorallocate($im, ...$sky[$idx]);
    });

    // пиксельные звёзды в сумеречном небе
    for ($i = 0; $i < 300; $i++) {
        $x = (int) (floor($b->rand(0, W - 1) / $s) * $s);
        $y = (int) (floor($b->rand(0, (int) (H * 0.40)) / $s) * $s);
        rectAt($im, $x, $y, $s, $s, imagecolorallocate($im, 236, 206, 190));
    }

    // закатное светило
    imagefilledellipse($im, (int) (0.17 * W), (int) (0.21 * H), 104, 104, imagecolorallocate($im, 226, 136, 96));
    imagefilledellipse($im, (int) (0.17 * W), (int) (0.21 * H), 76, 76, imagecolorallocate($im, 250, 196, 132));
    imagefilledellipse($im, (int) (0.17 * W), (int) (0.21 * H), 44, 44, imagecolorallocate($im, 255, 232, 186));

    dunesHorizon($b);

    // Обелиски, наполовину засыпанные дюнами
    duneObelisk($b, 0.40, 0.655, 30, 0.185);
    duneObelisk($b, 0.545, 0.695, 22, 0.110);
    duneObelisk($b, 0.735, 0.620, 36, 0.230);
    duneObelisk($b, 0.905, 0.700, 26, 0.150);

    dunesForeground($b);
    dunesEmbers($b, 170, $s);

    $b->save(dirname(__DIR__) . '/public/img/bg/dunes_ash.png');
}

/** Полузасыпанный обелиск на дюне. */
function duneObelisk(Bg $b, float $x, float $ridgeY, int $w, float $h): void
{
    $im  = $b->im;
    $cx  = (int) round($x * W);
    $top = (int) round(($ridgeY - $h) * H);
    $bot = (int) round(($ridgeY + 0.03) * H);
    $hh  = $bot - $top;

    // тень на песке
    imagefilledellipse($im, $cx + 26, $bot, $w * 3, 18, imagecolorallocate($im, 74, 34, 44));
    // корпус: тёмная правая грань, светлая левая
    rectAt($im, $cx - (int) ($w / 2), $top, $w, $hh, imagecolorallocate($im, 56, 40, 48));
    rectAt($im, $cx - (int) ($w / 2), $top, (int) ($w * 0.40), $hh, imagecolorallocate($im, 84, 60, 62));
    // выветренные руны
    for ($k = 0; $k < 5; $k++) {
        $yy = $top + 16 + $k * (int) ($hh / 6);
        rectAt($im, $cx - 7, $yy, 9, 4, imagecolorallocate($im, 28, 20, 28));
    }
    // обломанная верхушка
    imagefilledpolygon($im, [
        $cx - (int) ($w / 2), $top,
        $cx + (int) ($w / 2), $top,
        $cx - (int) ($w / 8), $top - 20,
        $cx - (int) ($w / 2) - 8, $top - 2,
    ], 4, imagecolorallocate($im, 72, 50, 56));
}

/** Янтарные угольки, дрейфующие в сумеречном ветру (пиксельные). */
function dunesEmbers(Bg $b, int $count, int $s): void
{
    $im = $b->im;
    for ($i = 0; $i < $count; $i++) {
        $x = (int) (floor($b->rand(0, W - 1) / $s) * $s);
        $y = (int) (floor($b->rand((int) (H * 0.26), (int) (H * 0.90)) / $s) * $s);
        $col = $b->chance(0.5)
            ? imagecolorallocate($im, 255, 190, 104)
            : imagecolorallocate($im, 250, 134, 72);
        rectAt($im, $x, $y, $s * $b->rand(1, 2), $s, $col);
    }
}

/** Дальние хребты и песчаная дымка за дюнами. */
function dunesHorizon(Bg $b): void
{
    $im = $b->im;

    // Дальний план: сиреневые хребты за дюнами
    $b->poly([[0.00, 0.61], [0.10, 0.55], [0.22, 0.60], [0.36, 0.53], [0.50, 0.59], [0.64, 0.54], [0.78, 0.50], [0.90, 0.57], [1.00, 0.52], [1.00, 0.66], [0.00, 0.66]],
        imagecolorallocate($im, 96, 58, 90));
    $b->poly([[0.00, 0.66], [0.14, 0.62], [0.30, 0.665], [0.46, 0.625], [0.62, 0.66], [0.80, 0.63], [1.00, 0.655], [1.00, 0.70], [0.00, 0.70]],
        imagecolorallocate($im, 70, 40, 70));

    // Песчаная дымка у горизонта
    $haze = imagecolorallocatealpha($im, 214, 140, 96, 96);
    for ($i = 0; $i < 40; $i++) {
        imagefilledellipse($im, $b->rand(0, W), (int) (0.60 * H) + $b->rand(-14, 14), $b->rand(160, 440), 24, $haze);
    }
}

/** Передний гребень дюны с подсветкой сверху. */
function dunesForeground(Bg $b): void
{
    $b->poly([[0.00, 0.995], [0.00, 0.900], [0.16, 0.925], [0.34, 0.975], [0.46, 1.0]],
        imagecolorallocate($b->im, 150, 70, 58));
    $b->line(0.00, 0.900, 0.16, 0.925, 3, imagecolorallocate($b->im, 232, 156, 96));
    $b->line(0.16, 0.925, 0.34, 0.975, 3, imagecolorallocate($b->im, 214, 138, 88));
    $b->poly([[1.00, 0.995], [1.00, 0.945], [0.84, 0.958], [0.72, 0.985], [0.70, 1.0]],
        imagecolorallocate($b->im, 138, 64, 54));
}

/** Шапка ели/сосны: ярус зелёных треугольников. */
function forestCanopy(Bg $b, float $x, float $baseY, float $width, float $height, array $rgb): void
{
    $im = $b->im;
    $tiers = 4;
    for ($k = 0; $k < $tiers; $k++) {
        $t  = $k / $tiers;
        $w  = $width * (1 - $t * 0.62);
        $yy = $baseY - $height * $t;
        $hh = $height / $tiers * 1.45;
        $c  = imagecolorallocate($im, min(255, $rgb[0] + (int) ($t * 26)), min(255, $rgb[1] + (int) ($t * 34)), min(255, $rgb[2] + (int) ($t * 26)));
        imagefilledpolygon($im, [
            (int) (($x - $w) * W), (int) ($yy * H),
            (int) (($x + $w) * W), (int) ($yy * H),
            (int) ($x * W), (int) (($yy - $hh) * H),
        ], 3, $c);
    }
}

// ---------------------------------------------------------------------------
// 4. frost_gorge — «Ледяной разлом» (16-бит пиксель-арт)
// ---------------------------------------------------------------------------
function bgFrostGorge(): void
{
    $b  = new Bg('frost-gorge-v1');
    $im = $b->im;
    $s  = 4;

    $ice = [
        [24, 46, 84], [34, 70, 116], [48, 100, 152], [72, 134, 184],
        [108, 174, 214], [156, 212, 236], [206, 240, 252],
    ];
    $wall = [
        [16, 26, 54], [22, 38, 74], [30, 54, 98], [40, 72, 118],
        [54, 92, 140], [78, 118, 164],
    ];

    // внутренние стены ущелья сходят к центру
    $leftEdge = static fn (float $y): float => 0.10 + 0.34 * (1 - $y);
    $rightEdge = static fn (float $y): float => 0.90 - 0.34 * (1 - $y);

    $b->pixels($s, static function (float $x, float $y) use ($b, $im, $leftEdge, $rightEdge, $ice, $wall): int {
        $l = $leftEdge($y);
        $r = $rightEdge($y);

        if ($x < $l || $x > $r) {
            // скальная стена: столбчатый лёд, чем выше — темнее
            $t = clamp01(1 - $y * 1.15);
            $t += sin($x * 46 + sin($y * 9) * 2.4) * 0.08;
            $t += sin($y * 24) * 0.05;
            $t += $b->chance(0.5) ? 0.02 : -0.02;
            $idx = max(0, min(count($wall) - 1, (int) round($t * (count($wall) - 1))));

            return imagecolorallocate($im, ...$wall[$idx]);
        }

        // глубина ущелья: туманность снизу, небо сверху
        $depth = 0.20 + $y * 0.80;
        $t = 0.86 - $depth * 0.72;
        $t += sin($x * 18 + $y * 6) * 0.04;
        $t += $b->chance(0.4) ? 0.018 : -0.018;
        $idx = max(0, min(count($ice) - 1, (int) round($t * (count($ice) - 1))));

        return imagecolorallocate($im, ...$ice[$idx]);
    });

    // Лунное зарево в глубине ущелья
    imagefilledellipse($im, (int) (0.50 * W), (int) (0.84 * H), 760, 300, imagecolorallocatealpha($im, 132, 186, 220, 60));
    imagefilledellipse($im, (int) (0.50 * W), (int) (0.90 * H), 460, 180, imagecolorallocatealpha($im, 190, 226, 246, 60));

    // Ледяные шпили на дне ущелья (дальний ряд — светлее)
    for ($i = 0; $i < 26; $i++) {
        $x  = 0.18 + $b->rand(0, 1000) / 1000 * 0.64;
        $hh = $b->rand(20, 62) / 100;
        $ww = $b->rand(9, 22) / 100;
        $b->poly([
            [$x - $ww / 2, 0.985],
            [$x + $ww / 2, 0.985],
            [$x, 0.985 - $hh],
        ], imagecolorallocate($im, 96, 140, 180));
        $b->line($x - $ww / 2, 0.985, $x, 0.985 - $hh, 5, imagecolorallocate($im, 140, 184, 216));
    }

    // Бледная луна над ущельем и её блик на льду
    imagefilledellipse($im, (int) (0.74 * W), (int) (0.15 * H), 120, 120, imagecolorallocate($im, 236, 244, 252));
    imagefilledellipse($im, (int) (0.74 * W) - 12, (int) (0.15 * H) - 10, 84, 84, imagecolorallocate($im, 250, 252, 255));
    imagefilledellipse($im, (int) (0.74 * W) + 20, (int) (0.15 * H) + 6, 26, 26, imagecolorallocate($im, 216, 228, 242));
    $b->glow(0.74, 0.15, 220, [170, 210, 240], 0.18);

    // Дальние пиллы (светлее — воздушная перспектива)
    frostPillar($b, 0.24, 0.42, 0.075, [62, 104, 148]);
    frostPillar($b, 0.76, 0.38, 0.085, [68, 112, 156]);
    frostPillar($b, 0.36, 0.55, 0.050, [80, 126, 168]);

    // Опоры моста: левая на краю скалы, правая — на далёком уступе
    frostBridgePost($b, 0.235, 0.545, 0.86, 18);
    frostBridgePost($b, 0.765, 0.545, 0.86, 18);
    // Растяжки тросов к берегам
    $ropeCol = [86, 78, 74];
    $b->line(0.115, 0.885, 0.235, 0.600, 2, imagecolorallocate($im, ...$ropeCol));
    $b->line(0.885, 0.885, 0.765, 0.600, 2, imagecolorallocate($im, ...$ropeCol));

    // Два пролёта моста с провисом к центру ущелья
    $plankCol = [96, 78, 62];
    frostBridgeSpan($b, [0.235, 0.600, 0, 0, 0.020], [0.500, 0.690, 0, 0, 0.015], $ropeCol, $plankCol, 0.052);
    frostBridgeSpan($b, [0.500, 0.690, 0, 0, 0.015], [0.765, 0.600, 0, 0, 0.020], $ropeCol, $plankCol, 0.052);

    // Передний план: скальные края с снегом и сапфировые пиллы
    $b->poly([[0.0, 1.0], [0.0, 0.735], [0.10, 0.775], [0.225, 0.845], [0.30, 0.985], [0.30, 1.0]],
        imagecolorallocate($im, 26, 38, 66));
    $b->poly([[1.0, 1.0], [1.0, 0.720], [0.90, 0.760], [0.785, 0.840], [0.72, 0.985], [0.72, 1.0]],
        imagecolorallocate($im, 30, 44, 74));
    frostSnowEdge($b, 0.742, 0.010, 7, 0.010, 0.222);
    frostSnowEdge($b, 0.728, 0.010, 7, 0.790, 0.992);

    frostPillar($b, 0.075, 0.40, 0.10, [44, 84, 132]);
    frostPillar($b, 0.125, 0.56, 0.055, [58, 102, 150]);
    frostPillar($b, 0.925, 0.34, 0.11, [40, 78, 126]);
    frostPillar($b, 0.875, 0.52, 0.060, [54, 96, 144]);

    // Снегопад: мелкие пиксельные хлопья
    for ($i = 0; $i < 420; $i++) {
        $x = (int) (floor($b->rand(0, W - 1) / 2) * 2);
        $y = (int) (floor($b->rand(0, H - 1) / 2) * 2);
        rectAt($im, $x, $y, 2, 2, imagecolorallocate($im, 236, 244, 252));
    }

    $b->save(dirname(__DIR__) . '/public/img/bg/frost_gorge.png');
}

// ---------------------------------------------------------------------------
// 5. basalt_gates — «Базальтовые врата» (16-бит пиксель-арт)
// ---------------------------------------------------------------------------
function bgBasaltGates(): void
{
    $b  = new Bg('basalt-gates-v1');
    $im = $b->im;
    $s  = 4;

    $sky = [
        [26, 16, 48], [46, 26, 74], [74, 40, 92], [104, 58, 104],
        [138, 78, 104], [176, 104, 96], [214, 146, 100],
    ];
    $ridgeAt = static function (float $x): float {
        $y = 0.63;
        $y += sin($x * 2.4 + 1.1) * 0.035;
        $y += sin($x * 6.3 + 0.3) * 0.012;
        $y -= smoothstep(0.58, 1.0, $x) * 0.06;

        return $y;
    };

    $b->pixels($s, static function (float $x, float $y) use ($b, $im, $sky, $ridgeAt): int {
        $ridge = $ridgeAt($x);

        // небо с драматичным набором фиолетово-оранжевых полос
        if ($y < $ridge) {
            $t = $y / max(0.02, $ridge);
            $t += sin($x * 14 + $y * 5) * 0.06;
            $idx = max(0, min(count($sky) - 1, (int) round($t * (count($sky) - 1))));

            return imagecolorallocate($im, ...$sky[$idx]);
        }

        // долина: от тёмного предгорья до раскалённой лавы у горизонта
        $d = ($y - $ridge) / 0.37;              // 0 у хребта, 1 внизу
        if ($d > 0.62) {
            $t = 0.10 - ($d - 0.62) * 0.28;     // передний план — почти чёрный базальт
            $t += sin($x * 37 + $y * 13) * 0.02;
            $valley = [[10, 8, 16], [16, 13, 24], [24, 19, 34], [34, 27, 46]];
            $idx = max(0, min(3, (int) round(clamp01(0.55 + $t) * 3)));

            return imagecolorallocate($im, ...$valley[$idx]);
        }

        $t = 1 - $d / 0.62;                      // 1 у хребта — зарево лавы
        $t += sin($x * 21 + $y * 7) * 0.05;
        $lava = [[206, 92, 44], [232, 128, 52], [246, 164, 76], [252, 202, 110], [255, 228, 160]];
        $idx = max(0, min(4, (int) round(clamp01($t) * 4)));

        return imagecolorallocate($im, ...$lava[$idx]);
    });

    // далёкий вулкан на горизонте
    $b->poly([[0.60, 0.640], [0.68, 0.520], [0.72, 0.512], [0.735, 0.545], [0.775, 0.545], [0.80, 0.640]],
        imagecolorallocate($im, 44, 30, 52));
    $b->poly([[0.68, 0.520], [0.72, 0.512], [0.735, 0.545], [0.700, 0.545]],
        imagecolorallocate($im, 92, 44, 52));
    imagefilledellipse($im, (int) (0.715 * W), (int) (0.508 * H), 64, 26, imagecolorallocate($im, 244, 128, 56));
    $b->glow(0.715, 0.505, 150, [250, 150, 70], 0.22);
    // дымный шлейф
    softClouds($b, [[0.70, 0.42, 0.05], [0.76, 0.36, 0.06], [0.83, 0.30, 0.07]], 26, [58, 40, 62], 100, [120, 260]);

    // столбчатые базальтовые силуэты на горизонте
    foreach ([[0.04, 0.560, 0.024], [0.09, 0.585, 0.018], [0.15, 0.545, 0.020], [0.86, 0.550, 0.022],
        [0.91, 0.575, 0.017], [0.96, 0.540, 0.021], [0.30, 0.595, 0.014], [0.53, 0.590, 0.015]] as [$sx, $st, $sw]) {
        $cx = (int) round($sx * W);
        $w  = (int) round($sw * W);
        $t0 = (int) round($st * H);
        imagefilledpolygon($im, [$cx - $w, 0.700 * H, $cx + $w, 0.700 * H, $cx + (int) ($w * 0.72), $t0, $cx - (int) ($w * 0.72), $t0],
            4, imagecolorallocate($im, 34, 24, 42));
        // раскалённая кромка у основания столба
        $b->glow($sx, 0.685, 40, [240, 120, 56], 0.18);
    }

    // Драматичные фиолетово-оранжевые грозовые облака
    for ($i = 0; $i < 46; $i++) {
        $x  = $b->rand(0, W);
        $y  = $b->rand((int) (H * 0.06), (int) (H * 0.44));
        $ww = $b->rand(140, 420);
        $hh = $b->rand(26, 66);
        $col = $b->chance(0.5)
            ? imagecolorallocatealpha($im, 96, 56, 112, 96)
            : imagecolorallocatealpha($im, 178, 96, 92, 108);
        imagefilledellipse($im, $x, $y, $ww, $hh, $col);
    }

    // Дальняя лавовая долина: свечение и трещины
    imagefilledellipse($im, (int) (0.50 * W), (int) (0.650 * H), 1600, 150, imagecolorallocatealpha($im, 248, 150, 70, 74));
    imagefilledellipse($im, (int) (0.50 * W), (int) (0.660 * H), 980, 84, imagecolorallocatealpha($im, 255, 208, 120, 60));

    // Лавовые реки в долине (ломаные линии с зеркальным блеском)
    $lava = imagecolorallocate($im, 250, 128, 52);
    $lavaHot = imagecolorallocate($im, 255, 208, 120);
    $branches = [[0.05, 0.700], [0.24, 0.690], [0.46, 0.712], [0.68, 0.688], [0.88, 0.704]];
    foreach ($branches as $i => [$bx, $by]) {
        $x = $bx;
        $y = $by;
        for ($k = 0; $k < 9; $k++) {
            $nx = $x + $b->rand(-5, 9) / 100;
            $ny = $y + $b->rand(-2, 3) / 100;
            imagesetthickness($im, $b->rand(2, 4));
            imageline($im, (int) ($x * W), (int) ($y * H), (int) ($nx * W), (int) ($ny * H), $lava);
            imageline($im, (int) ($x * W), (int) ($y * H) + 1, (int) ($nx * W), (int) ($ny * H) + 1, $lavaHot);
            imagesetthickness($im, 1);
            $x = $nx;
            $y = $ny;
        }
    }

    basaltColonnade($b);

    // Передняя базальтовая площадка: Врата стоят на ней, а не в воздухе
    $deck = imagecolorallocate($im, 22, 18, 32);
    $deckRim = imagecolorallocate($im, 44, 36, 56);
    $b->poly([[0.00, 1.0], [0.00, 0.965], [0.50, 0.905], [1.00, 0.965], [1.00, 1.0]], $deck);
    $b->line(0.00, 0.965, 0.50, 0.905, 4, $deckRim);
    $b->line(0.50, 0.905, 1.00, 0.965, 4, $deckRim);
    // раскалённые швы в базальте площадки
    for ($i = 0; $i < 16; $i++) {
        $x = 0.08 + $b->rand(0, 840) / 1000;
        $y = 0.925 + $b->rand(0, 60) / 1000;
        $b->line($x, $y, $x + $b->rand(30, 90) / W, $y + $b->rand(-4, 4) / H, 2, imagecolorallocate($im, 196, 82, 44));
    }

    // летящие угольки и пепел
    for ($i = 0; $i < 160; $i++) {
        $x = (int) (floor($b->rand(0, W - 1) / $s) * $s);
        $y = (int) (floor($b->rand((int) (H * 0.30), (int) (H * 0.95)) / $s) * $s);
        $col = $b->chance(0.6)
            ? imagecolorallocate($im, 252, 156, 76)
            : imagecolorallocate($im, 150, 142, 148);
        rectAt($im, $x, $y, $s, $s, $col);
    }

    $b->save(dirname(__DIR__) . '/public/img/bg/basalt_gates.png');
}

/**
 * Диспетчер генераторов. Выполняется после объявлений всех функций:
 * PHP поднимает объявления, поэтому вызов видит реализацию из любого места файла.
 */
function bg_main(array $argv): void
{
    $targets = [
        'astral' => 'bgAstralRift',
        'forest' => 'bgForestWhisper',
        'dunes'  => 'bgDunesAsh',
        'frost'  => 'bgFrostGorge',
        'basalt' => 'bgBasaltGates',
    ];

    $only = $argv[1] ?? 'all';
    if ($only !== 'all' && ! isset($targets[$only])) {
        fwrite(STDERR, 'Unknown target: ' . $only . PHP_EOL);
        exit(1);
    }

    $started = microtime(true);
    foreach ($targets as $key => $fn) {
        if ($only !== 'all' && $only !== $key) {
            continue;
        }
        $t0 = microtime(true);
        $fn();
        printf("%-7s ok (%.1f s)%s", $key, microtime(true) - $t0, PHP_EOL);
    }
    printf("Готово за %.1f с%s", microtime(true) - $started, PHP_EOL);
}

// ---------------------------------------------------------------------------
// 2. forest_whisper — «Шепчущая чаща» (16-бит пиксель-арт)
// ---------------------------------------------------------------------------
function bgForestWhisper(): void
{
    $b  = new Bg('forest-whisper-v1');
    $im = $b->im;
    $s  = 4;

    $sky = [
        [10, 20, 34], [18, 34, 50], [28, 52, 68], [40, 74, 86],
        [58, 100, 104], [86, 130, 122], [124, 164, 142],
    ];
    $ridgeAt = static function (float $x): float {
        return 0.66 + sin($x * 2.7 + 0.4) * 0.022 + sin($x * 7.1) * 0.008;
    };

    $b->pixels($s, static function (float $x, float $y) use ($b, $im, $sky, $ridgeAt): int {
        $ridge = $ridgeAt($x);
        if ($y >= $ridge) {
            // мох и папоротник: глубина леса, тёмно-зелёные слои
            $d = ($y - $ridge) / 0.34;
            $t = 0.30 - $d * 0.26;
            $t += sin($x * 41 + $y * 17) * 0.035;
            $t += $b->chance(0.5) ? 0.02 : -0.02;
            $hair = [
                [8, 24, 22], [14, 34, 30], [20, 46, 38], [28, 60, 46], [40, 76, 54], [58, 96, 64],
            ];
            $idx = max(0, min(5, (int) round(clamp01(0.55 + $t) * 5)));

            return imagecolorallocate($im, ...$hair[$idx]);
        }

        $t = $y / max(0.02, $ridge);
        $t += sin($x * 11 + $y * 7) * 0.05;
        $idx = max(0, min(count($sky) - 1, (int) round($t * (count($sky) - 1))));

        return imagecolorallocate($im, ...$sky[$idx]);
    });

    // Лунный свет, пробивающийся между кронами
    imagefilledellipse($im, (int) (0.63 * W), (int) (0.20 * H), 420, 260, imagecolorallocatealpha($im, 170, 220, 200, 104));
    $b->glow(0.63, 0.22, 300, [150, 214, 196], 0.14);

    // Стволы сосен и берёз в несколько планов (дальние — светлее, туманнее)
    $trunks = [
        // [x, ширина(доля H), верх, цвет, наклон]
        [0.035, 0.030, -0.05, [16, 30, 34], 0.006],
        [0.115, 0.022, -0.05, [26, 44, 46], -0.008],
        [0.215, 0.038, -0.05, [12, 26, 30], 0.010],
        [0.330, 0.018, -0.05, [34, 52, 54], 0.004],
        [0.455, 0.026, -0.05, [20, 36, 40], -0.006],
        [0.585, 0.016, -0.05, [40, 60, 58], 0.008],
        [0.700, 0.034, -0.05, [14, 28, 32], -0.010],
        [0.820, 0.020, -0.05, [30, 48, 50], 0.006],
        [0.925, 0.040, -0.05, [12, 24, 28], -0.006],
        [0.975, 0.022, -0.05, [34, 52, 54], 0.004],
    ];
    foreach ($trunks as $i => [$x, $w, $top, $rgb, $lean]) {
        $cw  = (int) round($w * H);
        $cx  = (int) round($x * W);
        $bot = (int) (0.80 * H);
        $t   = (int) ($top * H);
        $leanPx = (int) round($lean * W);
        imagefilledpolygon($im, [
            $cx - (int) ($cw / 2), $bot,
            $cx + (int) ($cw / 2), $bot,
            $cx + (int) ($cw * 0.32) + $leanPx, $t,
            $cx - (int) ($cw * 0.36) + $leanPx, $t,
        ], 4, imagecolorallocate($im, ...$rgb));
        // блик с лунной стороны
        rectAt($im, $cx - (int) ($cw / 2) + 2, $t, max(2, (int) ($cw * 0.26)), $bot - $t,
            imagecolorallocate($im, min(255, $rgb[0] + 22), min(255, $rgb[1] + 30), min(255, $rgb[2] + 26)));
        // берёзовые штрихи (у светлых стволов)
        if ($i % 3 === 1) {
            for ($k = 0; $k < 7; $k++) {
                $yy = $t + 30 + $k * 46 + $b->rand(-8, 8);
                rectAt($im, $cx - (int) ($cw / 2), $yy, (int) ($cw * 0.7), 3, imagecolorallocate($im, 14, 26, 28));
            }
        }
        // корни
        for ($k = -2; $k <= 2; $k++) {
            $b->line($x, 0.80, $x + $k * 0.007, 0.815, 3, imagecolorallocate($im, max(0, $rgb[0] - 4), $rgb[1], $rgb[2]));
        }
    }

    // Светящиеся синие грибы вдоль мшистой тропы
    $mushrooms = [[0.24, 0.72, 1.0], [0.30, 0.755, 0.7], [0.40, 0.71, 0.9], [0.47, 0.75, 0.6],
        [0.62, 0.70, 1.1], [0.72, 0.745, 0.8], [0.86, 0.715, 0.95], [0.56, 0.775, 0.55]];
    foreach ($mushrooms as [$mx, $my, $scale]) {
        $cx = (int) round($mx * W);
        $cy = (int) round($my * H);
        $capW = (int) (26 * $scale);
        $capH = (int) (14 * $scale);
        // ножка
        rectAt($im, $cx - (int) (3 * $scale), $cy, max(3, (int) (7 * $scale)), (int) (22 * $scale), imagecolorallocate($im, 176, 198, 214));
        // шляпка
        imagefilledellipse($im, $cx, $cy, $capW, $capH, imagecolorallocate($im, 74, 132, 226));
        imagefilledellipse($im, $cx - (int) (3 * $scale), $cy - (int) (3 * $scale), (int) ($capW * 0.6), (int) ($capH * 0.6), imagecolorallocate($im, 140, 200, 250));
        // пятнышки
        rectAt($im, $cx - 2, $cy - 5, 4, 4, imagecolorallocate($im, 216, 240, 255));
        $b->glow($mx, $my, (int) (90 * $scale), [70, 140, 240], 0.22);
    }

    // Деревянный указатель у тропы
    $sx = 0.665;
    $sy = 0.795;
    $post = imagecolorallocate($im, 78, 62, 46);
    $postLit = imagecolorallocate($im, 108, 86, 62);
    $b->line($sx, $sy, $sx + 0.004, $sy - 0.115, 8, $post);
    rectAt($im, (int) ($sx * W) - 6, (int) ($sy * H) - 6, 12, 8, imagecolorallocate($im, 46, 38, 30));
    // дощечка-стрелка
    imagefilledpolygon($im, [
        (int) ($sx * W) - 58, (int) ($sy * H) - 104,
        (int) ($sx * W) + 40, (int) ($sy * H) - 104,
        (int) ($sx * W) + 62, (int) ($sy * H) - 92,
        (int) ($sx * W) + 40, (int) ($sy * H) - 80,
        (int) ($sx * W) - 58, (int) ($sy * H) - 80,
    ], 5, $post);
    rectAt($im, (int) ($sx * W) - 58, (int) ($sy * H) - 104, 98, 5, $postLit);
    // «надпись» — выветренные зарубки
    for ($k = 0; $k < 4; $k++) {
        rectAt($im, (int) ($sx * W) - 46 + $k * 22, (int) ($sy * H) - 95, 14, 3, imagecolorallocate($im, 40, 32, 26));
    }

    // Мшистая каменная тропа (передний план)
    $path = imagecolorallocate($im, 52, 76, 66);
    $moss = imagecolorallocate($im, 74, 112, 82);
    for ($i = 0; $i < 26; $i++) {
        $t  = $i / 25;
        $yy = (int) ((0.60 + $t * 0.08) * H);
        $cxM = (int) ((0.50 + sin($t * 5.0) * 0.10 + ($t - 0.5) * 0.04) * W);
        $ww  = (int) (40 + $t * 260);
        imagefilledellipse($im, $cxM, (int) (H - 22 - $t * 70), $ww, (int) (18 + $t * 26), $path);
        rectAt($im, $cxM - (int) ($ww / 3), (int) (H - 26 - $t * 70), (int) ($ww * 0.5), 5, $moss);
    }

    // Светлячки
    for ($i = 0; $i < 70; $i++) {
        $fx = $b->rand(0, 1000) / 1000;
        $fy = 0.34 + $b->rand(0, 480) / 1000;
        imagefilledellipse($im, (int) ($fx * W), (int) ($fy * H), 4, 4, imagecolorallocate($im, 230, 250, 170));
        $b->glow($fx, $fy, 18, [190, 244, 120], 0.30);
    }

    // Кроны елей, смыкающиеся над чащей (дальний и ближний ярусы)
    $canopies = [
        [0.08, 0.62, 0.075, 0.40, [14, 30, 32]],
        [0.20, 0.58, 0.060, 0.34, [18, 36, 38]],
        [0.32, 0.56, 0.070, 0.38, [12, 28, 30]],
        [0.46, 0.55, 0.055, 0.32, [24, 44, 44]],
        [0.70, 0.56, 0.080, 0.40, [12, 26, 30]],
        [0.84, 0.57, 0.065, 0.36, [16, 32, 34]],
        [0.94, 0.60, 0.075, 0.38, [10, 24, 28]],
    ];
    foreach ($canopies as [$x, $y, $w, $h, $rgb]) {
        forestCanopy($b, $x, $y, $w, $h, $rgb);
    }

    $b->save(dirname(__DIR__) . '/public/img/bg/forest_whisper.png');
}

/** Столб (или обломок столба) базальтовой колоннады. */
function basaltColumn(Bg $b, float $x, float $top, float $width, int $h, bool $lit): void
{
    $im  = $b->im;
    $cx  = (int) round($x * W);
    $w   = (int) round($width * W);
    $ty  = (int) round($top * H);
    $dark  = $lit ? [34, 28, 48] : [22, 18, 32];
    $light = $lit ? [62, 52, 76] : [42, 36, 56];
    $rim   = $lit ? [136, 92, 74] : [84, 66, 68];

    imagefilledpolygon($im, [
        $cx - (int) ($w / 2), $ty,
        $cx + (int) ($w / 2), $ty,
        $cx + (int) ($w * 0.36), $ty + $h,
        $cx - (int) ($w * 0.36), $ty + $h,
    ], 4, imagecolorallocate($im, ...$dark));
    // левая освещённая грань
    rectAt($im, $cx - (int) ($w / 2), $ty, max(3, (int) ($w * 0.30)), $h, imagecolorallocate($im, ...$light));
    // горизонтальные «швы» базальта
    for ($yy = $ty + 26; $yy < $ty + $h; $yy += 34) {
        rectAt($im, $cx - (int) ($w / 2), $yy, $w, 2, imagecolorallocate($im, 14, 12, 20));
    }
    // тёплая кромка от зарева лавы
    $b->line($cx - $w / 2 / W, $ty / H, $cx - $w * 0.36 / W, ($ty + $h) / H, 2, imagecolorallocate($im, ...$rim));
}

/** Шестиугольная плита базальта (верхняя грань колонны). */
function basaltHex(Bg $b, float $x, float $y, float $r, array $tone): void
{
    $im = $b->im;
    $pts = [];
    for ($i = 0; $i < 6; $i++) {
        $a = deg2rad(60 * $i - 90);
        $pts[] = $x + cos($a) * $r;
        $pts[] = $y + sin($a) * $r * 0.42;
    }
    imagefilledpolygon($im, array_map('intval', $pts), 6, imagecolorallocate($im, ...$tone));
}

/** Колоннада «Врат»: две базальтовые опоры с перекладиной и ступени к площадке. */
function basaltColonnade(Bg $b): void
{
    $im  = $b->im;
    $top = 0.470;                       // верх постаментов
    $bot = 0.905;                       // линия передней площадки
    $half = 0.170;                      // расстояние от центра до оси опоры

    // Постаменты-опоры Врат: ступенчатый «пандус» из базальтовых блоков
    foreach ([-1, 1] as $side) {
        $x0 = 0.5 + $side * $half;
        // монолитная плита-основание под всей опорой
        $b->poly([
            [$x0 - 0.105, 0.880], [$x0 + 0.105, 0.880], [$x0 + 0.085, $bot], [$x0 - 0.085, $bot],
        ], imagecolorallocate($im, 34, 27, 46));
        $b->line($x0 - 0.105, 0.880, $x0 + 0.105, 0.880, 3, imagecolorallocate($im, 82, 66, 90));

        // нарастающие ступени: каждая следующая уже предыдущей
        for ($i = 0; $i < 5; $i++) {
            $yTop = 0.800 - $i * 0.066;
            $hw   = 0.098 - $i * 0.010;
            $b->poly([
                [$x0 - $hw, $yTop], [$x0 + $hw, $yTop], [$x0 + $hw, $yTop + 0.066], [$x0 - $hw, $yTop + 0.066],
            ], imagecolorallocate($im, 40 + $i * 3, 32 + $i * 2, 54 + $i * 3));
            // верхняя освещённая грань + раскалённый шов под ней
            $b->line($x0 - $hw, $yTop, $x0 + $hw, $yTop, 3, imagecolorallocate($im, 88, 70, 96));
            if ($i < 4) {
                $b->line($x0 - $hw, $yTop + 0.066, $x0 + $hw, $yTop + 0.066, 2, imagecolorallocate($im, 206, 96, 48));
            }
        }

        // основной столп Врат над ступенями
        $b->poly([
            [$x0 - 0.046, $top], [$x0 + 0.046, $top], [$x0 + 0.036, 0.800], [$x0 - 0.036, 0.800],
        ], imagecolorallocate($im, 42, 34, 56));
        $b->poly([
            [$x0 - 0.046, $top], [$x0 - 0.010, $top], [$x0 - 0.008, 0.800], [$x0 - 0.036, 0.800],
        ], imagecolorallocate($im, 70, 56, 80));
        // блоки столпа
        for ($yy = $top + 0.028; $yy < 0.790; $yy += 0.040) {
            $b->line($x0 - 0.044, $yy, $x0 + 0.044, $yy, 2, imagecolorallocate($im, 18, 14, 26));
        }
        // раскалённые прожилки в столпе
        for ($k = 0; $k < 4; $k++) {
            $yy = $top + 0.055 + $k * 0.060;
            $b->line($x0 + ($k % 2 ? 0.012 : -0.016), $yy, $x0 + ($k % 2 ? 0.036 : 0.006), $yy + 0.024, 2,
                imagecolorallocate($im, 238, 110, 52));
        }
        basaltHex($b, $x0 * W, $top * H, 0.048 * W * 1.05, [76, 62, 88]);
    }

    // Перекладина и фронтон Врат: прямоугольник по осветлённым постаментам
    $lintelTop = 0.395;
    $lintelBot = 0.470;
    $b->poly([
        [0.5 - $half - 0.075, $lintelTop], [0.5 + $half + 0.075, $lintelTop],
        [0.5 + $half + 0.075, $lintelBot], [0.5 - $half - 0.075, $lintelBot],
    ], imagecolorallocate($im, 30, 24, 40));
    $b->line(0.5 - $half - 0.075, $lintelTop, 0.5 + $half + 0.075, $lintelTop, 4, imagecolorallocate($im, 92, 74, 92));
    for ($i = 0; $i < 20; $i++) {
        $x = 0.5 - $half - 0.060 + $i * (($half * 2 + 0.120) / 20);
        $b->line($x, $lintelTop + 0.010, $x + 0.006, $lintelBot - 0.008, 2, imagecolorallocate($im, 244, 112, 52));
    }
    // фронтон-клин, усиливающий «портал»
    $b->poly([
        [0.5 - 0.070, $lintelTop], [0.5 + 0.070, $lintelTop], [0.5, $lintelTop - 0.055],
    ], imagecolorallocate($im, 34, 27, 44));
    $b->glow(0.5, ($lintelTop + $lintelBot) / 2, 300, [238, 108, 52], 0.20);

    // Раскалённые жилы на базальтовой площадке под вратами
    for ($i = 0; $i < 14; $i++) {
        $x = 0.30 + $b->rand(0, 400) / 1000;
        $y = 0.912 + $b->rand(0, 40) / 1000;
        $len = $b->rand(40, 120);
        $b->line($x, $y, $x + $len / W, $y + $b->rand(-4, 4) / H, 2, imagecolorallocate($im, 238, 104, 48));
        $b->glow($x, $y, 30, [242, 122, 54], 0.16);
    }
}

/** Участок верёвочного моста между опорами (пиксельная перспектива). */
function frostBridgeSpan(Bg $b, array $from, array $to, array $ropeColor, array $plankColor, float $sag): void
{
    $im    = $b->im;
    $rope  = imagecolorallocate($im, ...$ropeColor);
    $plank = imagecolorallocate($im, ...$plankColor);
    $deck  = $from[4];

    $steps = 46;
    $prev  = null;
    for ($i = 0; $i <= $steps; $i++) {
        $t = $i / $steps;
        $x = $from[0] + ($to[0] - $from[0]) * $t;
        $y = $from[1] + ($to[1] - $from[1]) * $t + sin($t * M_PI) * $sag;
        if ($prev !== null) {
            $b->line($prev[0], $prev[1] - 0.030, $x, $y - 0.030, 3, $rope); // поручень
            $b->line($prev[0], $prev[1], $x, $y, 4, $rope);                  // настил
        }
        if ($i % 3 === 0) {
            // доска настила + вертикальная стойка поручня
            rectAt($im, (int) ($x * W) - 5, (int) ($y * H), 11, max(3, (int) ($deck * H)), $plank);
            $b->line($x, $y - 0.030, $x, $y, 2, $rope);
        }
        $prev = [$x, $y];
    }
}

/** Ледяная пилла (столбчатый сапфировый лёд) с бликом по левой грани. */
function frostPillar(Bg $b, float $x, float $topY, float $w, array $tone): void
{
    $im = $b->im;
    $b->poly([
        [$x - $w / 2, 1.05],
        [$x + $w / 2, 1.05],
        [$x + $w * 0.34, $topY],
        [$x - $w * 0.30, $topY + 0.02],
    ], imagecolorallocate($im, ...$tone));
    $b->poly([
        [$x - $w / 2, 1.05],
        [$x - $w * 0.10, 1.05],
        [$x - $w * 0.02, $topY + 0.02],
        [$x - $w * 0.30, $topY + 0.02],
    ], imagecolorallocate($im, min(255, $tone[0] + 54), min(255, $tone[1] + 46), min(255, $tone[2] + 34)));
    // острый скол наверху
    $b->poly([
        [$x - $w * 0.30, $topY + 0.02],
        [$x + $w * 0.34, $topY],
        [$x + $w * 0.08, $topY - 0.06],
    ], imagecolorallocate($im, min(255, $tone[0] + 30), min(255, $tone[1] + 40), min(255, $tone[2] + 40)));
}

/** Снежная шапка на скальном краю. */
function frostSnowEdge(Bg $b, float $y, float $amp, int $thick, float $fromX, float $toX): void
{
    $im = $b->im;
    $snow = imagecolorallocate($im, 228, 240, 252);
    $shade = imagecolorallocate($im, 176, 206, 232);
    $x = $fromX;
    while ($x < $toX) {
        $yy = $y + sin($x * 9.5) * $amp + sin($x * 26) * $amp * 0.4;
        rectAt($im, (int) ($x * W), (int) ((($yy + 0.012) * H)), 18, 6, $shade);
        rectAt($im, (int) ($x * W), (int) ($yy * H), 18, $thick, $snow);
        $x += 0.0105;
    }
}

/** Опорный столб верёвочного моста. */
function frostBridgePost(Bg $b, float $x, float $topY, float $botY, int $w): void
{
    $im  = $b->im;
    $cx  = (int) round($x * W);
    $t   = (int) round($topY * H);
    $bt  = (int) round($botY * H);
    rectAt($im, $cx - (int) ($w / 2), $t, $w, $bt - $t, imagecolorallocate($im, 34, 40, 62));
    rectAt($im, $cx - (int) ($w / 2), $t, (int) ($w * 0.38), $bt - $t, imagecolorallocate($im, 62, 72, 100));
    // снежная шапка и сосульки
    rectAt($im, $cx - (int) ($w / 2) - 2, $t - 4, $w + 4, 6, imagecolorallocate($im, 226, 238, 250));
    for ($k = -1; $k <= 1; $k++) {
        $ix = $cx + $k * (int) ($w / 3);
        imagefilledpolygon($im, [$ix - 3, $t + 2, $ix + 3, $t + 2, $ix, $t + 16], 3, imagecolorallocate($im, 190, 224, 240));
    }
}

function clamp01(float $v): float
{
    return max(0.0, min(1.0, $v));
}


// ---------------------------------------------------------------------------
// Запуск: php tools/generate_bg.php [astral|forest|dunes|frost|basalt]
// ---------------------------------------------------------------------------
bg_main($argv);

