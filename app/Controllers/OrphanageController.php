<?php

namespace App\Controllers;

use App\Libraries\OrphanageService;

/**
 * Приют (/orphanage, дубль /town/orphanage): суточный фонд пожертвований золота.
 *
 * Пожертвования закрывают тиры 1–3 (общий фонд за сутки), а личный дневной
 * минимум (OrphanageService::DAILY_MIN) включает бафф опыта/золота/редкости,
 * который применяется в Путешествии (/walk).
 */
class OrphanageController extends Game
{
    /** GET /orphanage */
    public function index()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $status = OrphanageService::getStatus((int) $character->id);

        return view('game/orphanage', [
            'character' => $character,
            'status'    => $status,
        ]);
    }

    /** GET /orphanage/status — актуальный статус для обновления страницы без перезагрузки. */
    public function status()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        return $this->json([
            'success' => true,
            'status'  => OrphanageService::getStatus((int) $character->id),
            'state'   => $this->characterState($character),
        ]);
    }

    /** POST /orphanage/donate */
    public function donate()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        // Источник: gold (на руках, 2.5%) | bank_gold (в банке, 5%) | diamonds (без комиссии).
        $source = trim((string) $this->request->getPost('currency'));
        if (! in_array($source, ['gold', 'bank_gold', 'diamonds'], true)) {
            $source = 'gold';
        }

        $raw    = trim((string) $this->request->getPost('amount'));
        $amount = preg_match('/^\d{1,12}$/', $raw) ? (int) $raw : 0;

        $min = $source === 'diamonds' ? OrphanageService::MIN_DIAMOND_DONATION : OrphanageService::MIN_DONATION;
        if ($amount < $min) {
            return $this->json([
                'success' => false,
                'message' => $source === 'diamonds'
                    ? 'Введите не меньше ' . OrphanageService::MIN_DIAMOND_DONATION . ' изумруда.'
                    : 'Введите сумму не меньше ' . OrphanageService::MIN_DONATION . ' золота.',
                'status'  => OrphanageService::getStatus((int) $character->id),
            ]);
        }

        $result = OrphanageService::donate((int) $character->id, $source, $amount);
        $fresh  = $this->currentCharacter();

        return $this->json([
            'success'  => (bool) $result['success'],
            'message'  => (string) $result['message'],
            'amount'   => (int) ($result['amount'] ?? 0),
            'cost'     => (int) ($result['cost'] ?? 0),
            'fee'      => (int) ($result['fee'] ?? 0),
            'currency' => (string) ($result['currency'] ?? $source),
            'credited' => (int) ($result['credited'] ?? 0),
            'status'   => OrphanageService::getStatus((int) $character->id),
            'state'    => $fresh ? $this->characterState($fresh) : null,
        ]);
    }
}
