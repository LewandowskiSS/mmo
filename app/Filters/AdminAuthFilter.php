<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Security\Exceptions\PageNotFoundException;

class AdminAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $path = (string) $request->getPath();

        // Разрешаем вход только на страницы логина (GET/POST /admin/login)
        if (str_starts_with($path, '/admin/login') || $path === '/admin/login') {
            return null;
        }

        // Проверяем авторизацию: user_id в сессии
        $userId = service('session')->get('user_id');

        if (! $userId) {
            // Пользователь не авторизован в игре — 404, чтобы скрыть админку
            throw new PageNotFoundException('Admin panel not found.');
        }

        // Проверяем, что пользователь есть в admin_staff с is_active = 1
        $db = db_connect();
        $staffRow = $db->table('admin_staff')
            ->where('user_id', $userId)
            ->where('is_active', 1)
            ->limit(1)
            ->get()->getRow();

        if (! $staffRow) {
            // Есть аккаунт в игре, но нет админ-доступа — 404
            throw new PageNotFoundException('Admin panel not found.');
        }

        // Проверяем TTL ключа: если key_hash есть, но ключ истёк (key_expires_at < now)
        // или key_prefix пустой при наличии хеша — требуем повторный логин.
        if (! empty($staffRow->key_hash)) {
            $redis = service('redis');
            $key = 'admin:key:' . $staffRow->user_id;
            $storedHash = $redis->get($key);

            if (! $storedHash || $storedHash !== $staffRow->key_hash) {
                // Ключ в сессии не подтверждён или mismatch — пропускаем только login
                // Для всех остальных маршрутов — 404
                if (! str_starts_with($path, '/admin/login')) {
                    throw new PageNotFoundException('Admin panel not found.');
                }
            } else {
                // Ключ валиден, но проверяем истечение TTL 2 часа
                if ($staffRow->key_expires_at && strtotime($staffRow->key_expires_at) < time()) {
                    // Ключ истёк — требуем заново войти
                    if (! str_starts_with($path, '/admin/login')) {
                        throw new PageNotFoundException('Admin panel not found.');
                    }
                }
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}