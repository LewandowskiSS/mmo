<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Security\Exceptions\SecurityException;

/**
 * CSRF-фильтр для игры: при провале проверки токена AJAX-запросы получают
 * JSON 403 с актуальным токеном (фронтенд молча повторяет запрос), а обычные
 * POST-формы (вход/регистрация) уходят на системную обработку CI4.
 */
class CsrfGuard implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        /** @var \CodeIgniter\Security\Security $security */
        $security = service('security');

        try {
            $security->verify($request);
        } catch (SecurityException $e) {
            if (! $this->wantsJson($request)) {
                throw $e;
            }

            // Токен в запросе устарел/просрочен: выдаём свежий, чтобы клиент
            // повторил действие без перезагрузки страницы.
            $hash = $security->getHash();

            return service('response')
                ->setStatusCode(403)
                ->setHeader('X-CSRF-TOKEN', $hash)
                ->setHeader('X-CSRF-REFRESH', $hash)
                ->setJSON([
                    'success'   => false,
                    'csrf'      => true,
                    'csrf_hash' => $hash,
                    'message'   => 'Сессия обновилась. Повторяем действие…',
                ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Клиент всегда должен получить актуальный токен: заголовком X-CSRF-TOKEN
        // и полем csrf_hash в JSON. Регистрируется и в $globals['after'], иначе
        // CI4 не вызывает этот метод (алиас стоит только в 'before').
        if (! $request instanceof IncomingRequest) {
            return null;
        }

        $hash = service('security')->getHash();
        if (! $hash) {
            return null;
        }

        $response->setHeader('X-CSRF-TOKEN', $hash);

        if ($request->isAJAX() && str_contains((string) $response->getHeaderLine('Content-Type'), 'application/json')) {
            $body   = $response->getBody();
            $decoded = json_decode((string) $body, true);
            if (is_array($decoded) && ! isset($decoded['csrf_hash'])) {
                $decoded['csrf_hash'] = $hash;
                $response->setBody(json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }

        return $response;
    }

    private function wantsJson(IncomingRequest $request): bool
    {
        if ($request->isAJAX()) {
            return true;
        }

        $accept = strtolower($request->getHeaderLine('Accept'));
        if (str_contains($accept, 'application/json')) {
            return true;
        }

        // Запросы к внутренним JSON-эндпоинтам /game/* всегда отвечаем JSON.
        return str_starts_with($request->getPath(), 'game/');
    }
}
