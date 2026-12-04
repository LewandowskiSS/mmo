<?php

namespace App\Controllers;

use App\Models\CharacterModel;

/**
 * Изумрудный магазин (/emerald-store): покупки за изумруды.
 * Все покупки — в транзакции с SELECT ... FOR UPDATE по строке characters.
 */
class EmeraldStoreController extends Game
{
    /** Каталог товаров: id => [name, description, price, icon, kind, amount, price_from?]. */
    public const PRODUCTS = [
        'username_colour' => [
            'name'        => 'Цветной никнейм',
            'description' => 'Создайте сплошной, градиентный или анимированный цвет ника в конструкторе.',
            'price'       => 100,
            'icon'        => '/img/misc/character.png',
            'kind'        => 'link',
            'amount'      => 0,
            'price_from'  => true,
        ],
        'gold_key' => [
            'name'        => 'Золотой ключ',
            'description' => 'Пополняет запас золотых ключей для сундуков.',
            'price'       => 4,
            'icon'        => '/img/keys/gold.png',
            'kind'        => 'gold_key',
            'amount'      => 1,
        ],
        'energy_refill' => [
            'name'        => 'Восстановление энергии',
            'description' => 'Мгновенно восстанавливает энергию до максимума.',
            'price'       => 10,
            'icon'        => '/img/misc/energy.png',
            'kind'        => 'energy_refill',
            'amount'      => 0,
        ],
        'quest_refill' => [
            'name'        => 'Восстановление очков квестов',
            'description' => 'Восстанавливает очки квестов до максимума.',
            'price'       => 15,
            'icon'        => '/img/misc/quests.png',
            'kind'        => 'quest_refill',
            'amount'      => 0,
        ],
        'energy_max' => [
            'name'        => 'Расширение макс. энергии (+5)',
            'description' => 'Увеличивает максимальный запас энергии на 5.',
            'price'       => 35,
            'icon'        => '/img/misc/energy.png',
            'kind'        => 'energy_max',
            'amount'      => 5,
        ],
        'quest_max' => [
            'name'        => 'Расширение макс. очков квестов (+5)',
            'description' => 'Увеличивает максимальный запас очков квестов на 5.',
            'price'       => 40,
            'icon'        => '/img/misc/quests.png',
            'kind'        => 'quest_max',
            'amount'      => 5,
        ],
    ];

    public function index()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('game/emerald_store', [
            'character' => $character,
            'products'  => self::PRODUCTS,
            'diamonds'  => (int) ($character->diamonds ?? 0),
        ]);
    }

    public function buy()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $productId = (string) $this->request->getPost('product');
        if (! isset(self::PRODUCTS[$productId])) {
            return $this->response->setJSON(['success' => false, 'message' => 'Товар не найден']);
        }
        $product = self::PRODUCTS[$productId];
        if ($product['kind'] === 'link') {
            return $this->response->setJSON(['success' => false, 'message' => 'Этот товар недоступен для прямой покупки']);
        }

        $price = (int) $product['price'];
        $db    = db_connect();
        $db->transBegin();
        try {
            $row = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }
            if ((int) $row->diamonds < $price) {
                $db->transRollback();

                return $this->response->setJSON(['success' => false, 'message' => 'Недостаточно изумрудов (нужно ' . $price . ')']);
            }

            $update  = ['diamonds' => (int) $row->diamonds - $price];
            $message = 'Покупка совершена';

            switch ($product['kind']) {
                case 'gold_key':
                    $update['gold_keys'] = (int) ($row->gold_keys ?? 0) + (int) $product['amount'];
                    $message             = 'Куплен золотой ключ';
                    break;
                case 'energy_refill':
                    $update['energy']         = (int) $row->max_energy;
                    $update['last_energy_at'] = date('Y-m-d H:i:s');
                    $message                  = 'Энергия восстановлена';
                    break;
                case 'quest_refill':
                    $update['quest_points'] = (int) ($row->max_quest_points ?? 5);
                    $message                = 'Очки квестов восстановлены';
                    break;
                case 'energy_max':
                    $update['max_energy'] = (int) $row->max_energy + (int) $product['amount'];
                    $message              = 'Максимальная энергия увеличена на ' . (int) $product['amount'];
                    break;
                case 'quest_max':
                    $update['max_quest_points'] = (int) ($row->max_quest_points ?? 5) + (int) $product['amount'];
                    $update['quest_points']     = (int) ($row->quest_points ?? 5) + (int) $product['amount'];
                    $message                    = 'Максимальные очки квестов увеличены на ' . (int) $product['amount'];
                    break;
            }

            $db->table('characters')->where('id', (int) $row->id)->update($update);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Emerald purchase failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Emerald store purchase failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось выполнить покупку']);
        }

        $fresh = (new CharacterModel())->find($me->id);

        return $this->response->setJSON([
            'success'  => true,
            'message'  => $message,
            'diamonds' => (int) $fresh->diamonds,
            'state'    => $this->characterState($fresh),
            'quest'    => [
                'quest_points'     => (int) ($fresh->quest_points ?? 0),
                'max_quest_points' => (int) ($fresh->max_quest_points ?? 0),
            ],
        ]);
    }
}