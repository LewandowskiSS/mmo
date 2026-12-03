<?php

namespace App\Controllers;

use App\Models\CharacterModel;
use App\Models\ItemModel;

class CraftController extends Game
{
    private const MAX_QUANTITY = 100;
    private const REWARD_STEP_LEVELS = 5;
    private const MAX_REWARD_LEVEL = 100;

    /** Пути к PNG-иконкам наград (ключи и изумруд). */
    private const KEY_IMAGES = [
        'bronze' => '/img/keys/bronze.png',
        'silver' => '/img/keys/silver.png',
        'gold'   => '/img/keys/gold.png',
    ];

    private const KEY_NAMES = [
        'bronze' => 'Бронзовый ключ',
        'silver' => 'Серебряный ключ',
        'gold'   => 'Золотой ключ',
    ];

    /**
     * Таблица наград навыка «Плавильня» (референс SimpleMMO, только изумруды и ключи;
     * celestиal-материалы исключены). Награда выдаётся автоматически при переходе
     * через порог уровня 5, 10, 15, ... 100.
     */
    private const REWARD_TABLE = [
        5   => ['emeralds' => 0,  'bronze' => 2, 'silver' => 1, 'gold' => 0],
        10  => ['emeralds' => 5,  'bronze' => 2, 'silver' => 0, 'gold' => 0],
        15  => ['emeralds' => 10, 'bronze' => 1, 'silver' => 0, 'gold' => 0],
        20  => ['emeralds' => 10, 'bronze' => 0, 'silver' => 2, 'gold' => 0],
        25  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 3, 'gold' => 0],
        30  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 1, 'gold' => 0],
        35  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 4, 'gold' => 0],
        40  => ['emeralds' => 0,  'bronze' => 0, 'silver' => 0, 'gold' => 1],
        45  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 0, 'gold' => 1],
        50  => ['emeralds' => 25, 'bronze' => 0, 'silver' => 0, 'gold' => 2],
        55  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 0, 'gold' => 1],
        60  => ['emeralds' => 0,  'bronze' => 0, 'silver' => 3, 'gold' => 1],
        65  => ['emeralds' => 10, 'bronze' => 0, 'silver' => 0, 'gold' => 0],
        70  => ['emeralds' => 0,  'bronze' => 0, 'silver' => 0, 'gold' => 3],
        75  => ['emeralds' => 0,  'bronze' => 0, 'silver' => 0, 'gold' => 4],
        80  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 3, 'gold' => 3],
        85  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 3, 'gold' => 3],
        90  => ['emeralds' => 5,  'bronze' => 0, 'silver' => 0, 'gold' => 3],
        95  => ['emeralds' => 10, 'bronze' => 0, 'silver' => 0, 'gold' => 5],
        100 => ['emeralds' => 50, 'bronze' => 0, 'silver' => 0, 'gold' => 5],
    ];

    /** Каталог рецептов (задел под будущие категории). */
    private function recipes(): array
    {
        return [
            'copper_ingot' => [
                'slug'                 => 'copper_ingot',
                'name'                 => 'Медный слиток',
                'category'             => 'smelting',
                'image'                => '/img/ores/copper_ingot.png',
                'result_name'          => 'Медный слиток',
                'ingredient'           => 'Медная руда',
                'ingredient_img'       => '/img/ores/copper_ore.png',
                'ore_per_unit'         => 5,
                'seconds_per_unit'     => 15,
                'crafting_xp_per_unit' => 10,
            ],
            'iron_ingot' => [
                'slug'                 => 'iron_ingot',
                'name'                 => 'Железный слиток',
                'category'             => 'smelting',
                'image'                => '/img/ores/iron_ingot.png',
                'result_name'          => 'Железный слиток',
                'ingredient'           => 'Железная руда',
                'ingredient_img'       => '/img/ores/iron_ore.png',
                'ore_per_unit'         => 5,
                'seconds_per_unit'     => 20,
                'crafting_xp_per_unit' => 14,
            ],
        ];
    }

    public function index()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('game/craft', [
            'character' => $character,
            'initial'   => $this->buildState($character),
        ]);
    }

    public function state()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->craftError('Не авторизован', 401);
        }

        return $this->response->setJSON(['success' => true] + $this->buildState($character));
    }
    public function start()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->craftError('Не авторизован', 401);
        }

        $recipes = $this->recipes();
        $slug    = (string) $this->request->getPost('recipe');
        $qty     = (int) $this->request->getPost('quantity');
        $chosen  = (int) $this->request->getPost('materials');
        if (! isset($recipes[$slug])) {
            return $this->craftError('Неизвестный рецепт.');
        }
        if ($qty < 1 || $qty > self::MAX_QUANTITY) {
            return $this->craftError('Некорректное количество.');
        }
        $recipe   = $recipes[$slug];
        $required = $recipe['ore_per_unit'] * $qty;
        if ($chosen < $required) {
            return $this->craftError('Добавьте материалы для плавки.');
        }

        $resultItem = (new ItemModel())->where('name', $recipe['result_name'])->where('type', 'material')->first();
        $oreItem    = (new ItemModel())->where('name', $recipe['ingredient'])->where('type', 'material')->first();
        if (! $resultItem || ! $oreItem) {
            return $this->craftError('Предметы рецепта не найдены.', 500);
        }

        $db = db_connect();
        $db->transBegin();
        $row = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
        $row = $this->regenEnergy($row);

        $active = $db->query("SELECT id FROM crafting_sessions WHERE character_id = ? AND status = 'active' FOR UPDATE", [(int) $row->id])->getRow();
        if ($active) {
            return $this->craftRollback($db, 'Плавильня уже занята.');
        }

        $energyCost = max(1, (int) ceil($qty / 5));
        if ((int) $row->energy < $energyCost) {
            return $this->craftRollback($db, 'Недостаточно энергии.');
        }

        $stack = $db->query('SELECT * FROM storage WHERE character_id = ? AND item_id = ? FOR UPDATE', [(int) $row->id, (int) $oreItem->id])->getRow();
        if (! $stack || (int) $stack->quantity < $required) {
            return $this->craftRollback($db, 'Недостаточно руды в Хранилище.');
        }

        if ((int) $stack->quantity === $required) {
            $db->table('storage')->where('id', $stack->id)->delete();
        } else {
            $db->table('storage')->where('id', $stack->id)->update(['quantity' => (int) $stack->quantity - $required]);
        }

        $db->table('characters')->where('id', $row->id)->update([
            'energy'         => (int) $row->energy - $energyCost,
            'last_energy_at' => date('Y-m-d H:i:s'),
        ]);

        $now      = time();
        $duration = $recipe['seconds_per_unit'] * $qty;
        $db->table('crafting_sessions')->insert([
            'character_id'       => (int) $row->id,
            'recipe_slug'        => $slug,
            'result_item_id'     => (int) $resultItem->id,
            'quantity'           => $qty,
            'energy_spent'       => $energyCost,
            'crafting_xp_reward' => $recipe['crafting_xp_per_unit'] * $qty,
            'player_xp_reward'   => max(15, (int) $row->level * 8) * $qty,
            'started_at'         => date('Y-m-d H:i:s', $now),
            'finishes_at'        => date('Y-m-d H:i:s', $now + $duration),
            'status'             => 'active',
            'created_at'         => date('Y-m-d H:i:s', $now),
        ]);

        if ($db->transStatus() === false) {
            return $this->craftRollback($db, 'Не удалось запустить плавку.', 500);
        }
        $db->transCommit();

        $fresh = (new CharacterModel())->find($character->id);
        return $this->response->setJSON([
            'success' => true,
            'message' => 'Плавка началась.',
            'craft'   => $this->buildState($fresh),
            'state'   => $this->characterState($fresh),
        ]);
    }
    public function claim()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->craftError('Не авторизован', 401);
        }

        $db = db_connect();
        $db->transBegin();
        $row     = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
        $session = $db->query("SELECT * FROM crafting_sessions WHERE character_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1 FOR UPDATE", [(int) $row->id])->getRow();
        if (! $session) {
            return $this->craftRollback($db, 'Нет активной плавки.');
        }
        if (time() < strtotime((string) $session->finishes_at)) {
            return $this->craftRollback($db, 'Плавка ещё не завершена.');
        }

        // Слитки сразу в Хранилище — стакаем с существующей записью.
        $qty   = (int) $session->quantity;
        $stack = $db->query('SELECT * FROM storage WHERE character_id = ? AND item_id = ? FOR UPDATE', [(int) $row->id, (int) $session->result_item_id])->getRow();
        if ($stack) {
            $db->table('storage')->where('id', $stack->id)->update(['quantity' => (int) $stack->quantity + $qty]);
        } else {
            $db->table('storage')->insert([
                'character_id' => (int) $row->id,
                'item_id'      => (int) $session->result_item_id,
                'quantity'     => $qty,
            ]);
        }

        // Опыт навыка плавки и возможное повышение уровня.
        $craftXp      = (int) $row->crafting_xp + (int) $session->crafting_xp_reward;
        $craftLevel   = (int) $row->crafting_level;
        $levelsGained = 0;
        while ($craftXp >= $this->craftingXpNeeded($craftLevel)) {
            $craftXp -= $this->craftingXpNeeded($craftLevel);
            $craftLevel++;
            $levelsGained++;
        }
        $db->table('characters')->where('id', $row->id)->update(['crafting_level' => $craftLevel, 'crafting_xp' => $craftXp]);

        // Награды за ВСЕ пройденные пороги (10, 15, ...) — в той же транзакции
        // и под блокировкой строки персонажа, поэтому каждый порог выдаётся ровно один раз.
        $rewardLevels = [];
        $rewardPayout = ['emeralds' => 0, 'bronze' => 0, 'silver' => 0, 'gold' => 0];
        $pending      = $this->pendingRewardLevels((int) $row->crafting_claimed_level, (string) ($row->craft_rewards_claimed ?? ''), $craftLevel);
        if ($pending !== []) {
            $rewardLevels = $pending;
            $merged       = array_merge($pending, $this->claimedRewardLevels((int) $row->crafting_claimed_level, (string) ($row->craft_rewards_claimed ?? '')));
            $rewardPayout = $this->rewardTotals($pending);

            $db->table('characters')->where('id', $row->id)->update([
                'diamonds'               => (int) $row->diamonds + $rewardPayout['emeralds'],
                'bronze_keys'            => (int) ($row->bronze_keys ?? 0) + $rewardPayout['bronze'],
                'silver_keys'            => (int) ($row->silver_keys ?? 0) + $rewardPayout['silver'],
                'gold_keys'              => (int) ($row->gold_keys ?? 0) + $rewardPayout['gold'],
                'crafting_claimed_level' => max((int) $row->crafting_claimed_level, max($pending)),
                'craft_rewards_claimed'  => implode(',', $merged),
            ]);
        }

        $db->table('crafting_sessions')->where('id', $session->id)->update(['status' => 'claimed']);
        (new \App\Libraries\CollectionService())->unlockInTx($db, (int) $row->id, \App\Libraries\CollectionService::TYPE_ITEM, (int) $session->result_item_id);


        if ($db->transStatus() === false) {
            return $this->craftRollback($db, 'Не удалось забрать предметы.', 500);
        }
        $db->transCommit();

        // Общий опыт персонажа (+ возможный левел-ап) — штатным grantRewards().
        $fresh    = (new CharacterModel())->find($character->id);
        $newLevel = $this->grantRewards($fresh, (int) $session->player_xp_reward, 0);

        $recipes  = $this->recipes();
        $itemName = $recipes[$session->recipe_slug]['result_name'] ?? 'Предмет';
        $image    = $recipes[$session->recipe_slug]['image'] ?? '/img/ores/copper_ingot.png';
        $this->logEvent((int) $row->id, 'craft', "Выплавлено: {$itemName} (+{$qty})", 'common', $image);

        if ($rewardLevels !== []) {
            $this->logEvent(
                (int) $row->id,
                'craft',
                'Награда Плавильни (уровни ' . implode(', ', $rewardLevels) . '): ' . $this->rewardText($rewardPayout),
                'rare',
                '/img/misc/emerald.png'
            );
        }

        $fresh = (new CharacterModel())->find($character->id);
        return $this->response->setJSON([
            'success'           => true,
            'items'             => [['name' => $itemName, 'image' => $image, 'quantity' => $qty]],
            'crafting_xp'       => (int) $session->crafting_xp_reward,
            'player_xp'         => (int) $session->player_xp_reward,
            'crafting_level_up' => $levelsGained > 0,
            'player_level_up'   => $newLevel > (int) $row->level,
            'reward_levels'     => $rewardLevels,
            'reward_message'    => $rewardLevels === [] ? '' : $this->rewardMessage($rewardLevels, $rewardPayout),
            'craft'             => $this->buildState($fresh),
            'state'             => $this->characterState($fresh),
        ]);
    }

    /**
     * POST /craft/claim-reward — забрать ещё не выданные награды за пройденные пороги.
     * Фактически резервный путь: награды уже выдаются автоматически в `claim()`,
     * но если игрок перескочил пороги раньше (или упал ответ), кнопка их доначислит.
     */
    public function claimReward()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->craftError('Не авторизован', 401);
        }

        $db = db_connect();
        $db->transBegin();
        $row = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();

        $claimed = (int) ($row->crafting_claimed_level ?? 0);
        $state   = (string) ($row->craft_rewards_claimed ?? '');
        $pending = $this->pendingRewardLevels($claimed, $state, (int) $row->crafting_level);
        if ($pending === []) {
            return $this->craftRollback($db, 'Наград больше нет — все пороги получены.');
        }

        $payout = $this->rewardTotals($pending);
        $merged = array_merge($pending, $this->claimedRewardLevels($claimed, $state));

        $db->table('characters')->where('id', $row->id)->update([
            'diamonds'               => (int) $row->diamonds + $payout['emeralds'],
            'bronze_keys'            => (int) ($row->bronze_keys ?? 0) + $payout['bronze'],
            'silver_keys'            => (int) ($row->silver_keys ?? 0) + $payout['silver'],
            'gold_keys'              => (int) ($row->gold_keys ?? 0) + $payout['gold'],
            'crafting_claimed_level' => max($claimed, max($pending)),
            'craft_rewards_claimed'  => implode(',', $merged),
        ]);
        if ($db->transStatus() === false) {
            return $this->craftRollback($db, 'Не удалось выдать награду.', 500);
        }
        $db->transCommit();

        $this->logEvent(
            (int) $row->id,
            'craft',
            'Награда Плавильни (уровни ' . implode(', ', $pending) . '): ' . $this->rewardText($payout),
            'rare',
            '/img/misc/emerald.png'
        );

        $fresh = (new CharacterModel())->find($character->id);
        return $this->response->setJSON([
            'success'        => true,
            'message'        => $this->rewardMessage($pending, $payout),
            'reward_levels'  => $pending,
            'craft'          => $this->buildState($fresh),
            'state'          => $this->characterState($fresh),
        ]);
    }
    private function buildState($character): array
    {
        $character = $this->regenEnergy($character);
        $db        = db_connect();
        $recipes   = $this->recipes();
        $level     = (int) ($character->crafting_level ?? 1);
        $xp        = (int) ($character->crafting_xp ?? 0);

        $session = $db->query("SELECT * FROM crafting_sessions WHERE character_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [(int) $character->id])->getRow();
        $active  = null;
        if ($session) {
            $finishes = strtotime((string) $session->finishes_at);
            $started  = strtotime((string) $session->started_at);
            $recipe   = $recipes[$session->recipe_slug] ?? null;
            $active   = [
                'recipe'      => $session->recipe_slug,
                'name'        => $recipe['result_name'] ?? 'Предмет',
                'image'       => $recipe['image'] ?? '/img/ores/copper_ingot.png',
                'quantity'    => (int) $session->quantity,
                'total'       => max(1, $finishes - $started),
                'remaining'   => max(0, $finishes - time()),
                'ready'       => time() >= $finishes,
                'crafting_xp' => (int) $session->crafting_xp_reward,
                'player_xp'   => (int) $session->player_xp_reward,
            ];
        }

        // Материалы Хранилища (type = material).
        $materials = $db->table('storage')
            ->select('items.id, items.name, items.emoji AS image, storage.quantity')
            ->join('items', 'items.id = storage.item_id')
            ->where('storage.character_id', $character->id)
            ->where('items.type', 'material')
            ->orderBy('items.name', 'ASC')
            ->get()->getResult();
        $materialList = [];
        foreach ($materials as $m) {
            $materialList[] = ['id' => (int) $m->id, 'name' => $m->name, 'image' => $m->image, 'quantity' => (int) $m->quantity];
        }

        $claimedLevel = (int) ($character->crafting_claimed_level ?? 0);
        $claimedState = (string) ($character->craft_rewards_claimed ?? '');
        $claimedList  = $this->claimedRewardLevels($claimedLevel, $claimedState);
        $rewardLvl    = $this->nextRewardLevel($claimedLevel, $claimedState);

        // Полная сетка наград 5..100 для модалки «Награды за уровни».
        $milestones = [];
        foreach (self::REWARD_TABLE as $lvl => $row) {
            $items = [];
            if ($row['emeralds'] > 0) {
                $items[] = [
                    'key'      => 'emerald',
                    'name'     => 'Изумруд',
                    'image'    => '/img/misc/emerald.png',
                    'quantity' => $row['emeralds'],
                    'link'     => '',
                    'tone'     => 'emerald',
                ];
            }
            foreach (['bronze', 'silver', 'gold'] as $keyType) {
                if ($row[$keyType] > 0) {
                    $items[] = [
                        'key'      => $keyType,
                        'name'     => self::KEY_NAMES[$keyType],
                        'image'    => self::KEY_IMAGES[$keyType],
                        'quantity' => $row[$keyType],
                        'link'     => '',
                        'tone'     => $keyType,
                    ];
                }
            }
            $milestones[] = [
                'level'      => (int) $lvl,
                'items'      => $items,
                'text'       => $this->rewardText($row),
                'claimed'    => in_array((int) $lvl, $claimedList, true),
                'reached'    => $level >= (int) $lvl,
                'is_next'    => $rewardLvl === (int) $lvl,
            ];
        }

        $totals = $db->query("SELECT recipe_slug, SUM(quantity) AS qty FROM crafting_sessions WHERE character_id = ? AND status = 'claimed' GROUP BY recipe_slug", [(int) $character->id])->getResult();
        $ingots = 0;
        $items  = 0;
        foreach ($totals as $t) {
            $items += (int) $t->qty;
            if ($t->recipe_slug === 'copper_ingot') {
                $ingots += (int) $t->qty;
            }
        }

        $pendingRewards = $this->pendingRewardLevels($claimedLevel, $claimedState, $level);

        return [
            'level'        => $level,
            'xp'           => $xp,
            'xp_needed'    => $this->craftingXpNeeded($level),
            'energy'       => (int) $character->energy,
            'max_energy'   => (int) $character->max_energy,
            'player_level' => (int) $character->level,
            'keys'         => [
                'bronze' => (int) ($character->bronze_keys ?? 0),
                'silver' => (int) ($character->silver_keys ?? 0),
                'gold'   => (int) ($character->gold_keys ?? 0),
            ],
            'reward'       => [
                'level'     => $rewardLvl,
                'diamonds'  => $rewardLvl > 0 ? (int) self::REWARD_TABLE[$rewardLvl]['emeralds'] : 0,
                'can_claim' => $pendingRewards !== [],
                'pending'   => $pendingRewards,
            ],
            'milestones'   => $milestones,
            'claimed_count' => count($claimedList),
            'stats'        => ['ingots' => $ingots, 'items' => $items],
            'active'       => $active,
            'materials'    => $materialList,
            'recipes'      => array_values($recipes),
            'player_xp_per_unit' => max(15, (int) $character->level * 8),
            'max_quantity' => self::MAX_QUANTITY,
        ];
    }

    private function craftingXpNeeded(int $level): int
    {
        return 50 + ($level - 1) * 25;
    }

    /** Ближайший не полученный порог награды (5, 10, 15, ... 100); 0 — все пороги закрыты. */
    private function nextRewardLevel(int $claimedLevel, string $state = ''): int
    {
        $done = array_flip($this->claimedRewardLevels($claimedLevel, $state));
        foreach (array_keys(self::REWARD_TABLE) as $level) {
            if (! isset($done[$level])) {
                return (int) $level;
            }
        }

        return 0;
    }

    /**
     * Пороги (5..100), которые ещё НЕ выданы при текущем уровне навыка.
     * Учитывает и маркер `crafting_claimed_level` (всё до него — получено),
     * и журнал `craft_rewards_claimed` (точечные выдачи), поэтому каждый
     * порог выплачивается ровно один раз даже при прыжке через несколько уровней.
     *
     * @return int[]
     */
    private function pendingRewardLevels(int $claimedLevel, string $state, int $craftingLevel): array
    {
        $done    = array_flip($this->claimedRewardLevels($claimedLevel, $state));
        $pending = [];
        foreach (array_keys(self::REWARD_TABLE) as $level) {
            $level = (int) $level;
            if ($level <= $craftingLevel && $level <= self::MAX_REWARD_LEVEL && ! isset($done[$level])) {
                $pending[] = $level;
            }
        }

        return $pending;
    }

    /**
     * Уже выданные пороги: всё, что <= crafting_claimed_level, плюс журнал
     * `craft_rewards_claimed` (CSV, например "10,15,20"). Возвращает уникальный отсортированный список.
     *
     * @return int[]
     */
    private function claimedRewardLevels(int $claimedLevel, string $state): array
    {
        $levels = [];
        foreach (explode(',', $state) as $part) {
            $level = (int) trim($part);
            if ($level > 0) {
                $levels[$level] = true;
            }
        }
        foreach (array_keys(self::REWARD_TABLE) as $level) {
            if ((int) $level <= $claimedLevel) {
                $levels[(int) $level] = true;
            }
        }

        $list = array_keys($levels);
        sort($list);

        return $list;
    }

    /** Суммарная награда за набор порогов. */
    private function rewardTotals(array $levels): array
    {
        $total = ['emeralds' => 0, 'bronze' => 0, 'silver' => 0, 'gold' => 0];
        foreach ($levels as $level) {
            $reward = self::REWARD_TABLE[(int) $level] ?? null;
            if ($reward === null) {
                continue;
            }
            foreach ($total as $key => $_) {
                $total[$key] += (int) ($reward[$key] ?? 0);
            }
        }

        return $total;
    }

    /** Человекочитаемый список награды: «5 изумрудов, 2 бронзовых ключа». */
    private function rewardText(array $payout): string
    {
        $parts = [];
        if ($payout['emeralds'] > 0) {
            $parts[] = $payout['emeralds'] . ' ' . $this->plural($payout['emeralds'], 'изумруд', 'изумруда', 'изумрудов');
        }
        // «Бронзовый ключ» в сочетании с числом всегда в родительном падеже: бронзовый → бронзовых.
        $keys = [
            'bronze' => ['бронзовый', 'бронзовых'],
            'silver' => ['серебряный', 'серебряных'],
            'gold'   => ['золотой', 'золотых'],
        ];
        foreach ($keys as $key => [$one, $many]) {
            $count = (int) $payout[$key];
            if ($count > 0) {
                $form = $count % 10 === 1 && $count % 100 !== 11 ? $one : $many;
                $parts[] = $count . ' ' . $form . ' ' . $this->plural($count, 'ключ', 'ключа', 'ключей');
            }
        }

        return $parts === [] ? 'без награды' : implode(', ', $parts);
    }

    /** Текст уведомления при повышении уровня: «Награда за уровни 10, 15: 10 изумрудов, 2 бронзовых ключа». */
    private function rewardMessage(array $levels, array $payout): string
    {
        $count = count($levels);
        $title = $count === 1 ? 'Награда за уровень ' . $levels[0] : 'Награда за уровни ' . implode(', ', $levels);

        return $title . ': ' . $this->rewardText($payout) . '.';
    }

    /** Склонение существительного по числу. */
    private function plural(int $n, string $one, string $few, string $many): string
    {
        $mod100 = $n % 100;
        $mod10  = $n % 10;
        if ($mod100 >= 11 && $mod100 <= 14) {
            return $many;
        }
        if ($mod10 === 1) {
            return $one;
        }
        if ($mod10 >= 2 && $mod10 <= 4) {
            return $few;
        }

        return $many;
    }

    private function craftError(string $message, int $status = 200)
    {
        return $this->response->setStatusCode($status)->setJSON(['success' => false, 'message' => $message]);
    }

    private function craftRollback($db, string $message, int $status = 200)
    {
        $db->transRollback();
        return $this->craftError($message, $status);
    }
}



