<?php

namespace App\Libraries;

/**
 * Цвет никнейма: валидация, безопасный рендер CSS и цены.
 *
 * Поддерживает 4 типа стиля:
 *  - solid    — сплошной цвет (1 цвет);
 *  - gradient — линейный градиент (2..5 цветов + угол);
 *  - animated — анимированный градиент (тот же gradient + CSS-анимация);
 *  - preset   — фирменные анимации редкостей из проекта (exotic/ancient/mythic/celestial).
 *
 * ВСЕ входные данные строго валидируются (HEX `/^#[0-9a-fA-F]{6}$/`, угол 0..360,
 * минимальная яркость), поэтому подставить произвольный CSS/URL нельзя.
 */
class UsernameColour
{
    public const TYPE_SOLID    = 'solid';
    public const TYPE_GRADIENT = 'gradient';
    public const TYPE_ANIMATED = 'animated';
    public const TYPE_PRESET   = 'preset';

    /** Цены в изумрудах. */
    public const PRICES = [
        self::TYPE_SOLID    => 100,
        self::TYPE_GRADIENT => 150,
        self::TYPE_ANIMATED => 250,
        self::TYPE_PRESET   => 200,
    ];

    /** Минимальная относительная яркость цвета (иначе невидим на тёмном фоне). */
    public const MIN_LUMA = 0.08;

    /** Минимум и максимум цветов в градиенте. */
    public const MIN_COLORS = 2;
    public const MAX_COLORS = 5;

    /**
     * Пресеты редкостей: code => [label, cssClass].
     * CSS-классы `.username-preset-*` объявлены в layouts/main.php и рисуют
     * анимацию редкости строго внутри букв (background-clip: text) — без фоновой плашки.
     */
    public const PRESETS = [
        'exotic'    => ['Экзотический', 'username-preset-exotic'],
        'ancient'   => ['Древний', 'username-preset-ancient'],
        'mythic'    => ['Мифический', 'username-preset-mythic'],
        'celestial' => ['Небесный', 'username-preset-celestial'],
    ];

    /** Список пресетов для Alpine: [{code,label}]. */
    public static function presetList(): array
    {
        $out = [];
        foreach (self::PRESETS as $code => [$label, $class]) {
            $out[] = ['code' => $code, 'label' => $label, 'class' => $class];
        }

        return $out;
    }

    /** Цена стиля в изумрудах. */
    public static function price(string $type): int
    {
        return self::PRICES[$type] ?? 0;
    }

    /** Валиден ли HEX-цвет (#RRGGBB). */
    public static function isHex(string $color): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $color);
    }

    /** Относительная яркость цвета (WCAG). */
    public static function luminance(string $hex): float
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) !== 6) {
            return 0.0;
        }
        $ch = [];
        foreach ([0, 2, 4] as $i) {
            $v    = hexdec(substr($hex, $i, 2)) / 255;
            $ch[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $ch[0] + 0.7152 * $ch[1] + 0.0722 * $ch[2];
    }

    /** Цвет виден на тёмном фоне? */
    public static function isVisible(string $hex): bool
    {
        return self::isHex($hex) && self::luminance($hex) >= self::MIN_LUMA;
    }

    /** Угол в диапазоне 0..360. */
    public static function normalizeAngle(int $angle): int
    {
        $angle %= 360;
        if ($angle < 0) {
            $angle += 360;
        }

        return $angle;
    }

    /** Декодирование colors_json в массив HEX-строк. */
    public static function decodeColors($json): array
    {
        if (is_array($json)) {
            $raw = $json;
        } else {
            $raw = json_decode((string) $json, true);
        }
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $c) {
            if (is_string($c) && self::isHex($c)) {
                $out[] = strtolower($c);
            }
        }

        return $out;
    }

    /**
     * Безопасный рендер стиля `<span>` для ника.
     * Возвращает ['style' => '...', 'class' => '...'] — только безопасные значения,
     * собранные из провалидированных HEX-цветов и угла.
     *
     * @param object|array|null $colourRow строка character_username_colours
     */
    public static function renderStyle($colourRow): array
    {
        $row  = is_object($colourRow) ? $colourRow : (object) ((array) $colourRow);
        $type = (string) ($row->style_type ?? '');

        if ($type === self::TYPE_PRESET) {
            $code = (string) ($row->preset_code ?? '');
            if (! isset(self::PRESETS[$code])) {
                return ['style' => '', 'class' => ''];
            }

            return ['style' => '', 'class' => self::PRESETS[$code][1]];
        }

        if ($type === self::TYPE_SOLID) {
            $colors = self::decodeColors($row->colors_json ?? '');
            $color  = $colors[0] ?? '';
            if (! self::isVisible($color)) {
                return ['style' => '', 'class' => ''];
            }

            return ['style' => 'color: ' . $color . ';', 'class' => ''];
        }

        if ($type === self::TYPE_GRADIENT || $type === self::TYPE_ANIMATED) {
            $colors = self::decodeColors($row->colors_json ?? '');
            $colors = array_values(array_filter($colors, [self::class, 'isVisible']));
            if (count($colors) < self::MIN_COLORS) {
                return ['style' => '', 'class' => ''];
            }
            $angle = self::normalizeAngle((int) ($row->angle ?? 90));
            $stops = implode(', ', $colors);
            $css   = 'background: linear-gradient(' . $angle . 'deg, ' . $stops . ');'
                . ' -webkit-background-clip: text; background-clip: text;'
                . ' -webkit-text-fill-color: transparent; color: transparent;';
            if ($type === self::TYPE_ANIMATED) {
                $css .= ' background-size: 400% auto; animation: username-gradient 5s ease-in-out infinite alternate;';
            }

            return ['style' => $css, 'class' => ''];
        }

        return ['style' => '', 'class' => ''];
    }

    /**
     * Валидация запроса создания стиля.
     * Возвращает ['style' => [...]] при успехе либо ['error' => 'текст'].
     */
    public static function validateRequest($request): array
    {
        $type = (string) $request->getPost('style_type');

        if ($type === self::TYPE_PRESET) {
            $preset = (string) $request->getPost('preset_code');
            if (! isset(self::PRESETS[$preset])) {
                return ['error' => 'Выберите готовый стиль редкости'];
            }

            return ['style' => [
                'style_type'  => self::TYPE_PRESET,
                'preset_code' => $preset,
                'angle'       => 90,
                'colors_json' => json_encode([]),
            ]];
        }

        if (! in_array($type, [self::TYPE_SOLID, self::TYPE_GRADIENT, self::TYPE_ANIMATED], true)) {
            return ['error' => 'Неизвестный тип стиля'];
        }

        $colorsRaw = $request->getPost('colors');
        if (is_string($colorsRaw)) {
            $colorsRaw = json_decode($colorsRaw, true);
        }
        if (! is_array($colorsRaw)) {
            return ['error' => 'Укажите цвета'];
        }
        $colors = [];
        foreach ($colorsRaw as $c) {
            $c = trim((string) $c);
            if (! self::isHex($c)) {
                return ['error' => 'Недопустимый формат цвета'];
            }
            if (! self::isVisible($c)) {
                return ['error' => 'Цвет слишком тёмный и будет плохо виден'];
            }
            $colors[] = strtolower($c);
        }
        $colors = array_values(array_unique($colors));

        if ($type === self::TYPE_SOLID) {
            if (count($colors) < 1) {
                return ['error' => 'Выберите цвет'];
            }
        } elseif (count($colors) < self::MIN_COLORS || count($colors) > self::MAX_COLORS) {
            return ['error' => 'Градиент: от ' . self::MIN_COLORS . ' до ' . self::MAX_COLORS . ' цветов'];
        }

        $angleRaw = trim((string) $request->getPost('angle'));
        $angle    = preg_match('/^\d{1,3}$/', $angleRaw) ? (int) $angleRaw : 90;
        if ($angle > 360) {
            return ['error' => 'Угол должен быть от 0 до 360'];
        }

        return ['style' => [
            'style_type'  => $type,
            'preset_code' => null,
            'angle'       => self::normalizeAngle($angle),
            'colors_json' => json_encode($colors),
        ]];
    }

    /** Сериализация одной строки для JSON/Alpine. */
    public static function serializeRow(array $row): array
    {
        $render = self::renderStyle((object) $row);

        return [
            'id'          => (int) ($row['id'] ?? 0),
            'style_type'  => (string) ($row['style_type'] ?? ''),
            'preset_code' => $row['preset_code'] ?? null,
            'angle'       => (int) ($row['angle'] ?? 90),
            'colors'      => self::decodeColors($row['colors_json'] ?? ''),
            'is_equipped' => (int) ($row['is_equipped'] ?? 0),
            'style'       => $render['style'],
            'class'       => $render['class'],
        ];
    }

    /** Сериализация списка строк. */
    public static function serializeRows(array $rows): array
    {
        return array_map([self::class, 'serializeRow'], $rows);
    }

    /**
     * Рендер стиля активного цвета ника персонажа (для сайдбара/профилей).
     * Возвращает ['style' => '...', 'class' => '...']; пустые значения — стандартный цвет.
     */
    public static function activeStyle(int $characterId): array
    {
        $empty = ['style' => '', 'class' => ''];
        if ($characterId <= 0) {
            return $empty;
        }
        $db  = db_connect();
        $row = $db->table('characters')->select('active_username_colour_id')
            ->where('id', $characterId)->get()->getRow();
        $colourId = (int) ($row->active_username_colour_id ?? 0);
        if ($colourId <= 0) {
            return $empty;
        }
        $colour = $db->table('character_username_colours')->where('id', $colourId)
            ->where('character_id', $characterId)->get()->getRow();
        if (! $colour) {
            return $empty;
        }

        return self::renderStyle($colour);
    }
}

