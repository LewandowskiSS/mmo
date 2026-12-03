<?php

namespace App\Libraries;

/**
 * Каталог косметики профиля (фоны и пиксельные аватары).
 *
 * Единый источник правды для:
 *  - миграции/сида `CharacterCosmeticSeeder` (таблица `character_cosmetics`);
 *  - проверки владения при смене фона/аватара (`CharacterController::setCosmetic`);
 *  - будущей страницы «Коллекции» (Collections).
 *
 * Пути хранятся относительно `public/` (`img/bg/default.png`), в шаблоне
 * рендерятся как `base_url()`.
 */
class Cosmetics
{
    public const TYPE_BACKGROUND = 'background';
    public const TYPE_AVATAR     = 'avatar';

    public const DEFAULT_BACKGROUND = 'img/bg/default.png';
    public const DEFAULT_AVATAR     = 'img/avatars/default.png';

    /** Разрешённые каталоги (защита от подстановки произвольных путей). */
    public const ALLOWED_DIRS = ['img/bg/', 'img/avatars/'];

    /** Шаблоны косметики: code => [type, name, rarity, image_path, value]. */
    public const CATALOG = [
        // Фоны
        'bg_default' => [
            self::TYPE_BACKGROUND,
            'Сумрак Развилки',
            'common',
            'img/bg/default.png',
            0,
        ],
        'bg_exotic_dragon' => [
            self::TYPE_BACKGROUND,
            'Спектральный дракон',
            'exotic',
            'img/bg/exotic_dragon.png',
            25,
        ],
        // Аватары
        'avatar_default' => [
            self::TYPE_AVATAR,
            'Странник',
            'common',
            'img/avatars/default.png',
            0,
        ],
        'avatar_shadow_knight' => [
            self::TYPE_AVATAR,
            'Тёмный рыцарь',
            'epic',
            'img/avatars/shadow_knight.png',
            12,
        ],
    ];

    /**
     * Сериализуемый для JSON список косметики одного типа (для Alpine):
     * сама коллекционная косметика помечается `owned`.
     *
     * @param string $type   background|avatar
     * @param string $active путь текущего фона/аватара персонажа
     */
    public static function options(string $type, string $active): array
    {
        $out = [];
        foreach (self::CATALOG as $code => [$t, $name, $rarity, $path, $value]) {
            if ($t !== $type) {
                continue;
            }
            $out[] = [
                'code'   => $code,
                'name'   => $name,
                'rarity' => $rarity,
                'path'   => $path,
                'value'  => (int) $value,
                'owned'  => true,
                'active' => $path === $active,
            ];
        }

        return $out;
    }

    /** Запись каталога по коду нужного типа либо null. */
    public static function find(string $type, string $code): ?array
    {
        if (! isset(self::CATALOG[$code])) {
            return null;
        }
        [$t, $name, $rarity, $path, $value] = self::CATALOG[$code];
        if ($t !== $type) {
            return null;
        }

        return [
            'code'   => $code,
            'type'   => $t,
            'name'   => $name,
            'rarity' => $rarity,
            'path'   => $path,
            'value'  => (int) $value,
        ];
    }

    /**
     * Нормализация пути косметики: относительный путь внутри разрешённых
     * каталогов, существующий файл. Иначе — путь по умолчанию.
     */
    public static function resolvePath(string $path, string $type): string
    {
        $default = $type === self::TYPE_AVATAR ? self::DEFAULT_AVATAR : self::DEFAULT_BACKGROUND;

        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, '..')) {
            return $default;
        }

        $allowed = false;
        foreach (self::ALLOWED_DIRS as $dir) {
            if (str_starts_with($path, $dir)) {
                $allowed = true;
                break;
            }
        }
        if (! $allowed || preg_match('/[^a-z0-9_\-.\/]/i', $path)) {
            return $default;
        }
        if (! is_file(FCPATH . $path)) {
            return $default;
        }

        return $path;
    }

    /**
     * Безопасное значение для inline-атрибута `style="...url('...')"` в шаблонах.
     * Путь идёт через строгий `resolvePath()` (белый список каталогов, запрет `..`,
     * проверка `is_file()`), затем экранируется `esc(..., 'attr')`, а кавычки/скобки
     * процентно-кодируются — подставить CSS/URL через поле косметики нельзя.
     */
    public static function cssUrl(?string $path, string $type = self::TYPE_BACKGROUND): string
    {
        $safe = self::resolvePath((string) $path, $type);
        $safe = str_replace(["'", '"', '(', ')', '\\'], ['%27', '%22', '%28', '%29', '%5C'], $safe);

        return esc($safe, 'attr');
    }

    /**
     * Полностью собранное значение inline-стиля баннера (градиент + url()).
     * Возвращает готовую строку для атрибута `style`; путь проходит строгий
     * `resolvePath()` и процентное кодирование опасных для CSS символов.
     */
    public static function backgroundStyle(?string $path, string $gradient): string
    {
        $safe = self::resolvePath((string) $path, self::TYPE_BACKGROUND);
        $safe = str_replace(["'", '"', '(', ')', '\\', '&'], ['%27', '%22', '%28', '%29', '%5C', '%26'], $safe);

        return $gradient . "url('" . $safe . "'); background-size: cover; background-position: center;";
    }

    /** Путь фона персонажа для шаблона/JSON (с фолбэком на default). */
    public static function backgroundPath(?string $path): string
    {
        return self::resolvePath((string) $path, self::TYPE_BACKGROUND);
    }

    /** Путь аватара персонажа для шаблона/JSON (с фолбэком на default). */
    public static function avatarPath(?string $path): string
    {
        return self::resolvePath((string) $path, self::TYPE_AVATAR);
    }
}
