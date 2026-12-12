<?php

namespace App\Libraries;

use Redis;
use Throwable;

/**
 * Трекер онлайна на Redis 8.6.1 (DB 0 того же сервера, что кеш и сессии).
 *
 * Живое присутствие персонажей хранится в Sorted Set `online:characters`:
 *   ZADD online:characters <unix-время> <character_id>
 *   ZREMRANGEBYSCORE online:characters -inf <now - 300>   // окно 5 минут
 *   ZCOUNT online:characters <now - 300> +inf            // сколько игроков реально «в игре»
 *
 * Ключ вынесен в одну константу, чтобы его можно было сбрасывать/чистить
 * независимо от сессий (`ci_session:*`) и кеша.
 *
 * Сервис НИКОГДА не роняет страницу: если Redis недоступен (сервер выключен
 * в OSPanel), все вызовы возвращают безопасные значения (0 / false), а
 * последняя успешная отметка активности не влияет на игровую логику.
 */
class RedisTracker
{
    /** Сколько секунд игрок считается онлайн после последнего действия. */
    public const WINDOW_SECONDS = 300;

    /** Ключ Sorted Set с присутствием персонажей. */
    public const ONLINE_KEY = 'online:characters';

    /** Таймаут подключения (секунды). */
    private const CONNECT_TIMEOUT = 0.5;

    /**
     * Одно соединение на запрос. `null` — ещё не пробовали,
     * `false` — Redis недоступен (повторного подключения не будет).
     *
     * @var Redis|false|null
     */
    private static Redis|false|null $connection = null;

    /**
     * Совместимость с PHP 7-синтаксисом кеша не нужна (проект на PHP 8.4):
     * используем union-тип, он объявлен выше в docblock для наглядности.
     */

    /** Готовое соединение или `false`, если Redis недоступен. */
    public static function connection(): Redis|false
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        if (! extension_loaded('redis') || ! class_exists(Redis::class)) {
            self::$connection = false;

            return false;
        }

        $config = self::config();

        try {
            $redis = new Redis();
            $ok    = $config['persistent']
                ? $redis->pconnect($config['host'], $config['port'], self::CONNECT_TIMEOUT, 'mmo_online')
                : $redis->connect($config['host'], $config['port'], self::CONNECT_TIMEOUT);
            if ($ok === false) {
                self::$connection = false;

                return false;
            }
            if ($config['password'] !== null && $config['password'] !== '') {
                $redis->auth($config['password']);
            }
            $redis->select($config['database']);

            self::$connection = $redis;
        } catch (Throwable $e) {
            log_message('debug', 'RedisTracker: Redis недоступен — {message}', ['message' => $e->getMessage()]);
            self::$connection = false;
        }

        return self::$connection;
    }

    /** Host/port/database подключения — берутся из cache.redis (единая точка настройки). */
    private static function config(): array
    {
        $cache = config('Cache')->redis;

        return [
            'host'       => (string) ($cache['host'] ?? '127.0.1.22'),
            'port'       => (int) ($cache['port'] ?? 6379),
            'password'   => $cache['password'] ?? null,
            'database'   => (int) ($cache['database'] ?? 0),
            'persistent' => (bool) ($cache['persistent'] ?? false),
        ];
    }

    /**
     * Отметить действие персонажа (шаг /walk, удар /battle, загрузка /dashboard).
     * Чистит записи старше окна, поэтому ZSET не растёт бесконечно.
     */
    public static function touch(int $characterId): bool
    {
        if ($characterId <= 0) {
            return false;
        }

        $redis = self::connection();
        if ($redis === false) {
            return false;
        }

        $now = time();

        try {
            $redis->multi(\Redis::PIPELINE)
                ->zAdd(self::ONLINE_KEY, $now, (string) $characterId)
                ->zRemRangeByScore(self::ONLINE_KEY, '-inf', (string) ($now - self::WINDOW_SECONDS))
                ->exec();

            return true;
        } catch (Throwable $e) {
            log_message('debug', 'RedisTracker::touch failed: {message}', ['message' => $e->getMessage()]);
            self::$connection = false;

            return false;
        }
    }

    /** Сколько уникальных персонажей «в игре» сейчас (окно 5 минут). */
    public static function onlineCount(): int
    {
        $redis = self::connection();
        if ($redis === false) {
            return 0;
        }

        try {
            $count = $redis->zCount(self::ONLINE_KEY, (string) (time() - self::WINDOW_SECONDS), '+inf');

            return is_int($count) ? max(0, $count) : 0;
        } catch (Throwable $e) {
            log_message('debug', 'RedisTracker::onlineCount failed: {message}', ['message' => $e->getMessage()]);
            self::$connection = false;

            return 0;
        }
    }

    /** Доступен ли Redis прямо сейчас (для бейджа «Redis» в админке/дашборде). */
    public static function isAvailable(): bool
    {
        $redis = self::connection();
        if ($redis === false) {
            return false;
        }

        try {
            return (bool) $redis->ping();
        } catch (Throwable $e) {
            self::$connection = false;

            return false;
        }
    }

    /** Версия сервера Redis (например «8.6.1») или null, если недоступен. */
    public static function version(): ?string
    {
        $redis = self::connection();
        if ($redis === false) {
            return null;
        }

        try {
            $info = $redis->info();

            return isset($info['redis_version']) ? (string) $info['redis_version'] : null;
        } catch (Throwable $e) {
            self::$connection = false;

            return null;
        }
    }
}
