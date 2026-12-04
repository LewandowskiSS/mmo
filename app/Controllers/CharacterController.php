<?php

namespace App\Controllers;

use App\Libraries\Cosmetics;
use App\Models\CharacterModel;

/**
 * Страница управления персонажем (/user/character):
 * срезы характеристик, распределение свободных очков, девиз, смена имени и номера профиля.
 */
class CharacterController extends Game
{
    /** Стоимость смены имени в изумрудах. */
    public const RENAME_COST = 10;
    /** Стоимость смены номера профиля в изумрудах. */
    public const NUMBER_COST = 25;

    public function index()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $character = $this->regenEnergy($character);
        $character = $this->regenHp($character);

        return view('user/character', [
            'character' => $character,
            'seed'      => $this->statPayload($character),
            'bgPath'    => Cosmetics::backgroundPath($character->profile_bg ?? null),
            'avatarPath' => Cosmetics::avatarPath($character->profile_avatar ?? null),
            'bgUrl'     => base_url(Cosmetics::backgroundPath($character->profile_bg ?? null)),
            'avatarUrl' => base_url(Cosmetics::avatarPath($character->profile_avatar ?? null)),
        ]);
    }

    /** Распределение свободных очков в Атаку или Защиту (AJAX). */
    public function allocate()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $stat      = (string) $this->request->getPost('stat');
        $amountRaw = trim((string) $this->request->getPost('amount'));
        $amount    = preg_match('/^\d{1,9}$/', $amountRaw) ? (int) $amountRaw : 0;

        if (! in_array($stat, ['attack', 'defense'], true)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неизвестная характеристика']);
        }
        if ($amount < 1) {
            return $this->response->setJSON(['success' => false, 'message' => 'Укажите количество очков (не менее 1)']);
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $row = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }

            $free = (int) ($row->stat_points ?? 0);
            if ($amount > $free) {
                $db->transRollback();

                return $this->response->setJSON([
                    'success' => false,
                    'message' => $free > 0 ? "Доступно только {$free} очков" : 'Свободных очков нет',
                ]);
            }

            $field = $stat === 'attack' ? 'allocated_attack' : 'allocated_defense';
            $db->table('characters')->where('id', $row->id)->update([
                'stat_points' => $free - $amount,
                $field        => (int) ($row->{$field} ?? 0) + $amount,
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Allocate update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Stat allocate failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось распределить очки']);
        }

        $fresh = (new CharacterModel())->find($me->id);

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Готово! Ваши характеристики обновлены!',
            'stat'      => $stat,
            'amount'    => $amount,
            'label'     => $stat === 'attack' ? 'Атака' : 'Защита',
            'character' => $this->statPayload($fresh),
            'state'     => $this->characterState($fresh),
        ]);
    }


    /** Сохранение девиза (та же логика и поле, что в публичном профиле). */
    public function motto()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $motto = trim((string) $this->request->getPost('motto'));
        $motto = preg_replace('/\s+/u', ' ', $motto) ?? '';

        if (mb_strlen($motto) > 100) {
            return $this->response->setJSON(['success' => false, 'message' => 'Девиз: не более 100 символов']);
        }
        if (preg_match('/[<>]/u', $motto)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Недопустимые символы < и >']);
        }

        (new CharacterModel())->update($me->id, ['motto' => $motto]);
        $fresh = (new CharacterModel())->find($me->id);

        return $this->response->setJSON([
            'success'   => true,
            'message'   => $motto === '' ? 'Девиз удалён' : 'Девиз обновлён',
            'motto'     => $motto,
            'character' => $this->statPayload($fresh),
        ]);
    }

    /** Смена имени за 10 изумрудов. */
    public function rename()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $name = trim((string) $this->request->getPost('name'));

        if (mb_strlen($name) < 3 || mb_strlen($name) > 20) {
            return $this->response->setJSON(['success' => false, 'message' => 'Имя: от 3 до 20 символов']);
        }
        if (! preg_match('/^[a-zA-Z0-9а-яА-ЯёЁ]+$/u', $name)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Разрешены только буквы и цифры']);
        }
        if ($name === (string) $me->name) {
            return $this->response->setJSON(['success' => false, 'message' => 'Это имя уже ваше']);
        }

        $taken = (new CharacterModel())
            ->where('name', $name)
            ->where('id !=', (int) $me->id)
            ->countAllResults();
        if ($taken > 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Это имя уже занято']);
        }

        $result = $this->spendDiamonds((int) $me->id, self::RENAME_COST, ['name' => $name]);
        if ($result !== true) {
            return $this->response->setJSON(['success' => false, 'message' => $result]);
        }

        $this->logEvent((int) $me->id, 'profile', 'Смена имени: ' . $me->name . ' → ' . $name, 'epic');
        $fresh = (new CharacterModel())->find($me->id);

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Имя изменено!',
            'character' => $this->statPayload($fresh),
            'state'     => $this->characterState($fresh),
        ]);
    }


    /** Смена 4-значного номера профиля за 25 изумрудов. */
    public function number()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $tag = trim((string) $this->request->getPost('number'));
        if (! preg_match('/^\d{4}$/', $tag)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Номер должен состоять ровно из 4 цифр']);
        }
        if ($tag === (string) $me->tag) {
            return $this->response->setJSON(['success' => false, 'message' => 'Этот номер уже ваш']);
        }

        $taken = (new CharacterModel())
            ->where('name', (string) $me->name)
            ->where('tag', $tag)
            ->where('id !=', (int) $me->id)
            ->countAllResults();
        if ($taken > 0) {
            return $this->response->setJSON(['success' => false, 'message' => 'Такая пара имени и номера уже существует']);
        }

        $result = $this->spendDiamonds((int) $me->id, self::NUMBER_COST, ['tag' => $tag]);
        if ($result !== true) {
            return $this->response->setJSON(['success' => false, 'message' => $result]);
        }

        $this->logEvent((int) $me->id, 'profile', 'Смена номера профиля: #' . $me->tag . ' → #' . $tag, 'rare');
        $fresh = (new CharacterModel())->find($me->id);

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Номер профиля изменён!',
            'character' => $this->statPayload($fresh),
            'state'     => $this->characterState($fresh),
        ]);
    }

    /**
     * Смена фона/аватара профиля из доступных персонажу (AJAX).
     * POST `/character/set-cosmetic` (дубль `user/character/cosmetic`).
     * Параметры: `type` = background|avatar, `code` = ключ каталога Cosmetics::CATALOG.
     */
    public function setCosmetic()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $type = (string) $this->request->getPost('type');
        $code = trim((string) $this->request->getPost('code'));

        if (! in_array($type, [Cosmetics::TYPE_BACKGROUND, Cosmetics::TYPE_AVATAR], true)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неизвестный тип косметики']);
        }

        $cosmetic = Cosmetics::find($type, $code);
        if ($cosmetic === null) {
            return $this->response->setJSON(['success' => false, 'message' => 'Такой косметики нет в каталоге']);
        }

        // Жёсткая проверка владения: всё не дефолтное должно быть открыто в Коллекциях.
        $activePath = $type === Cosmetics::TYPE_AVATAR
            ? Cosmetics::avatarPath($me->profile_avatar ?? null)
            : Cosmetics::backgroundPath($me->profile_bg ?? null);
        if (! Cosmetics::isUnlocked((int) $me->id, $type, $code, $activePath)) {
            return $this->response->setStatusCode(403)->setJSON([
                'success' => false,
                'locked'  => true,
                'message' => 'Эта косметика ещё не открыта. Соберите её в Коллекциях.',
            ]);
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $row = $db->query('SELECT id FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }

            $field = $type === Cosmetics::TYPE_AVATAR ? 'profile_avatar' : 'profile_bg';
            $db->table('characters')->where('id', (int) $row->id)->update([$field => $cosmetic['path']]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Cosmetic update failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Cosmetic update failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось сменить косметику']);
        }

        $fresh = (new CharacterModel())->find($me->id);
        $label = $type === Cosmetics::TYPE_AVATAR ? 'Аватар' : 'Фон';

        return $this->response->setJSON([
            'success' => true,
            'message' => $label . ' изменён: ' . $cosmetic['name'],
            'type'    => $type,
            'code'    => $code,
            'path'    => $cosmetic['path'],
            'url'     => base_url($cosmetic['path']),
            'character' => $this->statPayload($fresh),
        ]);
    }

    /** Страница конструктора цвета никнейма (/user/character/username-colour). */
    public function username_colour()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $db = db_connect();
        $colours = $db->table('character_username_colours')
            ->where('character_id', (int) $character->id)
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();

        $activeId  = (int) ($character->active_username_colour_id ?? 0);
        $activeRow = null;
        foreach ($colours as $c) {
            if ((int) $c['id'] === $activeId) {
                $activeRow = $c;
                break;
            }
        }

        return view('user/username_colour', [
            'character' => $character,
            'diamonds'  => (int) ($character->diamonds ?? 0),
            'seed'      => json_encode([
                'id'       => (int) $character->id,
                'name'     => (string) $character->name,
                'diamonds' => (int) ($character->diamonds ?? 0),
                'colours'  => \App\Libraries\UsernameColour::serializeRows($colours),
                'active'   => $activeRow ? \App\Libraries\UsernameColour::serializeRow($activeRow) : null,
                'prices'   => \App\Libraries\UsernameColour::PRICES,
                'presets'  => \App\Libraries\UsernameColour::presetList(),
            ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP),
        ]);
    }

    /** Создание и покупка нового стиля ника (POST /user/character/username-colour/create). */
    public function createUsernameColour()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $result = \App\Libraries\UsernameColour::validateRequest($this->request);
        if (isset($result['error'])) {
            return $this->response->setJSON(['success' => false, 'message' => $result['error']]);
        }

        $style = $result['style'];
        $price = \App\Libraries\UsernameColour::price($style['style_type']);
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

            $db->table('character_username_colours')->where('character_id', (int) $row->id)->update(['is_equipped' => 0]);
            $db->table('character_username_colours')->insert([
                'character_id' => (int) $row->id,
                'style_type'   => $style['style_type'],
                'preset_code'  => $style['preset_code'],
                'angle'        => $style['angle'],
                'colors_json'  => $style['colors_json'],
                'is_equipped'  => 1,
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
            $newId = (int) $db->insertID();
            $db->table('characters')->where('id', (int) $row->id)->update([
                'diamonds'                  => (int) $row->diamonds - $price,
                'active_username_colour_id' => $newId,
            ]);

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Create username colour failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Create username colour failed: {message}', ['message' => $e->getMessage()]);
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось создать цвет']);
        }

        $fresh   = (new CharacterModel())->find($me->id);
        $colours = $db->table('character_username_colours')->where('character_id', (int) $me->id)->orderBy('id', 'DESC')->get()->getResultArray();
        $styleRow = (object) [
            'style_type'  => $style['style_type'],
            'preset_code' => $style['preset_code'],
            'angle'       => $style['angle'],
            'colors_json' => $style['colors_json'],
        ];

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Цвет ника создан и надет!',
            'colours'   => \App\Libraries\UsernameColour::serializeRows($colours),
            'active_id' => $newId,
            'diamonds'  => (int) $fresh->diamonds,
            'name'      => (string) $fresh->name,
            'style'     => \App\Libraries\UsernameColour::renderStyle($styleRow),
            'character' => $this->statPayload($fresh),
            'state'     => $this->characterState($fresh),
        ]);
    }

    /** Сброс активного стиля ника (бесплатно, не удаляя из списка). */
    public function resetUsernameColour()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }

        $db = db_connect();
        $db->transBegin();
        try {
            $row = $db->query('SELECT id FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }
            $db->table('character_username_colours')->where('character_id', (int) $row->id)->update(['is_equipped' => 0]);
            $db->table('characters')->where('id', (int) $row->id)->update(['active_username_colour_id' => null]);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Reset username colour failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось сбросить цвет']);
        }

        $fresh   = (new CharacterModel())->find($me->id);
        $colours = $db->table('character_username_colours')->where('character_id', (int) $me->id)->orderBy('id', 'DESC')->get()->getResultArray();

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Цвет ника сброшен по умолчанию',
            'colours'   => \App\Libraries\UsernameColour::serializeRows($colours),
            'active_id' => null,
            'character' => $this->statPayload($fresh),
        ]);
    }

    /** Надеть один из сохранённых стилей (POST /user/character/username-colour/{id}). */
    public function toggleUsernameColour($id = null)
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }
        $colourId = (int) $id;
        if ($colourId < 1) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неверный стиль']);
        }

        $db    = db_connect();
        $found = $db->table('character_username_colours')->where('id', $colourId)->where('character_id', (int) $me->id)->get()->getRow();
        if (! $found) {
            return $this->response->setJSON(['success' => false, 'message' => 'Стиль не найден']);
        }

        $db->transBegin();
        try {
            $row = $db->query('SELECT id FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }
            $db->table('character_username_colours')->where('character_id', (int) $row->id)->update(['is_equipped' => 0]);
            $db->table('character_username_colours')->where('id', $colourId)->where('character_id', (int) $row->id)->update(['is_equipped' => 1]);
            $db->table('characters')->where('id', (int) $row->id)->update(['active_username_colour_id' => $colourId]);
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Equip username colour failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось надеть стиль']);
        }

        $fresh   = (new CharacterModel())->find($me->id);
        $colours = $db->table('character_username_colours')->where('character_id', (int) $me->id)->orderBy('id', 'DESC')->get()->getResultArray();

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Стиль надет',
            'colours'   => \App\Libraries\UsernameColour::serializeRows($colours),
            'active_id' => $colourId,
            'style'     => \App\Libraries\UsernameColour::renderStyle((object) $found),
            'character' => $this->statPayload($fresh),
        ]);
    }

    /** Удалить сохранённый стиль (POST /user/character/username-colour/{id}/delete). */
    public function deleteUsernameColour($id = null)
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->unauthorized();
        }
        $colourId = (int) $id;
        if ($colourId < 1) {
            return $this->response->setJSON(['success' => false, 'message' => 'Неверный стиль']);
        }

        $db    = db_connect();
        $found = $db->table('character_username_colours')->where('id', $colourId)->where('character_id', (int) $me->id)->get()->getRow();
        if (! $found) {
            return $this->response->setJSON(['success' => false, 'message' => 'Стиль не найден']);
        }

        $db->transBegin();
        try {
            $row = $db->query('SELECT id, active_username_colour_id FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }
            // Если удаляем активный — снимаем активный цвет по умолчанию.
            if ((int) ($row->active_username_colour_id ?? 0) === $colourId) {
                $db->table('characters')->where('id', (int) $row->id)->update(['active_username_colour_id' => null]);
            }
            $db->table('character_username_colours')->where('id', $colourId)->where('character_id', (int) $row->id)->delete();
            if ($db->transStatus() === false) {
                throw new \RuntimeException('Delete username colour failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось удалить стиль']);
        }

        $fresh   = (new CharacterModel())->find($me->id);
        $colours = $db->table('character_username_colours')->where('character_id', (int) $me->id)->orderBy('id', 'DESC')->get()->getResultArray();
        $activeId = (int) ($fresh->active_username_colour_id ?? 0);

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Стиль удалён',
            'colours'   => \App\Libraries\UsernameColour::serializeRows($colours),
            'active_id' => $activeId ?: null,
            'character' => $this->statPayload($fresh),
        ]);
    }

    /**
     * Атомарное списание изумрудов вместе с целевым апдейтом (транзакция + FOR UPDATE).
     * Возвращает true при успехе либо строку с текстом ошибки.
     */
    private function spendDiamonds(int $characterId, int $cost, array $extra = [])
    {
        $db = db_connect();
        $db->transBegin();
        try {
            $row = $db->query('SELECT id, diamonds FROM characters WHERE id = ? FOR UPDATE', [$characterId])->getRow();
            if (! $row) {
                throw new \RuntimeException('Character not found');
            }
            if ((int) $row->diamonds < $cost) {
                $db->transRollback();

                return 'Недостаточно изумрудов (нужно ' . $cost . ')';
            }

            $db->table('characters')->where('id', $row->id)->update(
                array_merge($extra, ['diamonds' => (int) $row->diamonds - $cost])
            );

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Diamond spending failed');
            }
            $db->transCommit();

            return true;
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Diamond spending failed: {message}', ['message' => $e->getMessage()]);

            return 'Не удалось выполнить операцию';
        }
    }

    /** Срез статов по источникам + данные шапки, навыков и прогресса. */
    private function statPayload($character): array
    {
        $equipped = self::equippedStatTotals((int) $character->id);

        $base = [
            'attack'  => (int) $character->attack,
            'defense' => (int) $character->defense,
        ];
        $allocated = [
            'attack'  => (int) ($character->allocated_attack ?? 0),
            'defense' => (int) ($character->allocated_defense ?? 0),
        ];
        $bonus = [
            'attack'  => (int) ($character->bonus_attack ?? 0),
            'defense' => (int) ($character->bonus_defense ?? 0),
        ];

        $stats = [];
        foreach (['attack', 'defense'] as $key) {
            $stats[$key] = [
                'person'   => $base[$key] + $allocated[$key],
                'equipped' => $equipped[$key],
                'bonus'    => $bonus[$key],
                'total'    => $base[$key] + $allocated[$key] + $equipped[$key] + $bonus[$key],
            ];
        }

        $hp     = (int) $character->hp;
        $maxHp  = max(1, (int) $character->max_hp);
        $energy = (int) $character->energy;
        $maxEn  = max(1, (int) $character->max_energy);

        return [
            'id'          => (int) $character->id,
            'name'        => (string) $character->name,
            'tag'         => (string) ($character->tag ?? '0000'),
            'level'       => (int) $character->level,
            'motto'       => (string) ($character->motto ?? ''),
            'diamonds'    => (int) ($character->diamonds ?? 0),
            'stat_points' => (int) ($character->stat_points ?? 0),
            'stats'       => $stats,
            'skills'      => [
                'mining_level'   => (int) ($character->mining_level ?? 1),
                'crafting_level' => (int) ($character->crafting_level ?? 1),
            ],
            'progress'    => [
                'hp'             => $hp,
                'max_hp'         => $maxHp,
                'hp_percent'     => min(100, (int) round($hp / $maxHp * 100)),
                'energy'         => $energy,
                'max_energy'     => $maxEn,
                'energy_percent' => min(100, (int) round($energy / $maxEn * 100)),
            ],
            'slots'       => $this->slotPayload($character),
            'nameStyle'   => \App\Libraries\UsernameColour::activeStyle((int) $character->id)['style'],
            'nameClass'   => \App\Libraries\UsernameColour::activeStyle((int) $character->id)['class'],
            'cosmetics'   => [
                'bg'     => Cosmetics::backgroundPath($character->profile_bg ?? null),
                'avatar' => Cosmetics::avatarPath($character->profile_avatar ?? null),
                'options' => [
                    Cosmetics::TYPE_BACKGROUND => Cosmetics::variants(
                        Cosmetics::TYPE_BACKGROUND,
                        Cosmetics::backgroundPath($character->profile_bg ?? null),
                        Cosmetics::unlockedCodes((int) $character->id, Cosmetics::TYPE_BACKGROUND, Cosmetics::backgroundPath($character->profile_bg ?? null))
                    ),
                    Cosmetics::TYPE_AVATAR => Cosmetics::variants(
                        Cosmetics::TYPE_AVATAR,
                        Cosmetics::avatarPath($character->profile_avatar ?? null),
                        Cosmetics::unlockedCodes((int) $character->id, Cosmetics::TYPE_AVATAR, Cosmetics::avatarPath($character->profile_avatar ?? null))
                    ),
                ],
            ],
        ];
    }

    /** Данные 8 слотов экипировки для вкладки «Снаряжение». */
    private function slotPayload($character): array
    {
        $slots = self::equippedSlots((int) $character->id);
        $out   = [];

        foreach (\App\Config\ItemLevels::EQUIP_SLOTS as $slot) {
            $item = $slots[$slot] ?? null;
            $out[] = [
                'key'    => $slot,
                'label'  => \App\Config\ItemLevels::SLOT_NAMES[$slot],
                'icon'   => $item ? game_icon_src((string) $item['emoji'], (string) $item['type']) : '',
                'name'   => $item['name'] ?? '',
                'rarity' => $item['rarity'] ?? '',
                'stat'   => $item['stat'] ?? '',
                'level'  => (int) ($item['item_level'] ?? 0),
                'value'  => (int) ($item['rolled_value'] ?? 0),
            ];
        }

        return $out;
    }

    private function unauthorized()
    {
        return $this->response->setStatusCode(401)->setJSON([
            'success' => false,
            'message' => 'Не авторизован',
        ]);
    }
}
