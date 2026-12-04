<?php

namespace App\Libraries;

/**
 * Коллекции персонажа (`/collections`).
 *
 * Единая точка учёта собранных позиций:
 *  - предметы (`items`, entity_id = items.id),
 *  - фоны и аватары (entity_id = character_cosmetics.id каталога,
 *    где `character_id IS NULL`).
 *
 * Вставки идемпотентны (`INSERT IGNORE` + UNIQUE(character_id, entity_type, entity_id)),
 * наградные сундуки фиксируются в `character_collection_chests`.
 */
class CollectionService
{
    public const TYPE_ITEM       = 'item';
    public const TYPE_BACKGROUND = 'background';
    public const TYPE_AVATAR     = 'avatar';

    public const TYPES = [self::TYPE_ITEM, self::TYPE_BACKGROUND, self::TYPE_AVATAR];

    /** Шаг прогресса наградного сундука (уникальных открытий на один сундук). */
    public const CHEST_STEP = 30;

    /** Идемпотентная разблокировка позиции коллекции. */
    public function unlock(int $characterId, string $entityType, int $entityId): bool
    {
        if ($characterId < 1 || $entityId < 1 || ! in_array($entityType, self::TYPES, true)) {
            return false;
        }

        $db = db_connect();
        $db->query(
            'INSERT IGNORE INTO character_collections (character_id, entity_type, entity_id, unlocked_at) VALUES (?, ?, ?, ?)',
            [$characterId, $entityType, $entityId, date('Y-m-d H:i:s')]
        );

        return $db->affectedRows() > 0;
    }

    /** Идемпотентная разблокировка в уже открытой транзакции. */
    public function unlockInTx($db, int $characterId, string $entityType, int $entityId): bool
    {
        if ($characterId < 1 || $entityId < 1 || ! in_array($entityType, self::TYPES, true)) {
            return false;
        }

        $db->query(
            'INSERT IGNORE INTO character_collections (character_id, entity_type, entity_id, unlocked_at) VALUES (?, ?, ?, ?)',
            [$characterId, $entityType, $entityId, date('Y-m-d H:i:s')]
        );

        return true;
    }

    /** Разблокировка предмета по `items.id`. */
    public function unlockItem(int $characterId, int $itemId): bool
    {
        return $this->unlock($characterId, self::TYPE_ITEM, $itemId);
    }

    /**
     * Разблокировка косметики по коду каталога (`Cosmetics::CATALOG`).
     * Ключ ищется в `character_cosmetics` (шаблоны `character_id IS NULL`).
     */
    public function unlockCosmetic(int $characterId, string $type, string $code, $db = null): bool
    {
        if (! in_array($type, [self::TYPE_BACKGROUND, self::TYPE_AVATAR], true)) {
            return false;
        }

        $db   = $db ?? db_connect();
        $row  = $db->table('character_cosmetics')
            ->where('character_id', null)
            ->where('type', $type)
            ->where('code', $code)
            ->get()->getRow();

        if (! $row) {
            return false;
        }

        return $this->unlockInTx($db, $characterId, $type, (int) $row->id);
    }

    /** Дефолтные фон/аватар открыты у каждого персонажа автоматически. */
    public function grantDefaults(int $characterId, $db = null): void
    {
        $this->unlockCosmetic($characterId, self::TYPE_BACKGROUND, 'bg_default', $db);
        $this->unlockCosmetic($characterId, self::TYPE_AVATAR, 'avatar_default', $db);

        // Фоны стартового набора (`is_default = 1` в каталоге Cosmetics).
        foreach (Cosmetics::defaultCodes(self::TYPE_BACKGROUND) as $code) {
            $this->unlockCosmetic($characterId, self::TYPE_BACKGROUND, $code, $db);
        }
    }

    /** Открыт ли предмет у персонажа. */
    public function has(int $characterId, string $entityType, int $entityId): bool
    {
        if ($characterId < 1 || $entityId < 1) {
            return false;
        }

        return db_connect()
            ->table('character_collections')
            ->where('character_id', $characterId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->countAllResults() > 0;
    }

    /** Все `entity_id` одного типа (ключ — id, значение — дата разблокировки). */
    public function unlockedMap(int $characterId, string $entityType): array
    {
        $rows = db_connect()
            ->table('character_collections')
            ->select('entity_id, unlocked_at')
            ->where('character_id', $characterId)
            ->where('entity_type', $entityType)
            ->get()->getResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->entity_id] = (string) $row->unlocked_at;
        }

        return $map;
    }

    /** Количество уникальных открытий категории. */
    public function count(int $characterId, string $entityType): int
    {
        if ($characterId < 1 || ! in_array($entityType, self::TYPES, true)) {
            return 0;
        }

        return db_connect()
            ->table('character_collections')
            ->where('character_id', $characterId)
            ->where('entity_type', $entityType)
            ->countAllResults();
    }

    /**
     * Прогресс наградных сундуков категории: сколько порогов получено,
     * какой следующий и сколько уникальных открытий до него осталось.
     *
     * @return array{unlocked:int,total:int,step:int,in_step:int,percent:int,milestone:int,next_milestone:int,to_next:int,claimable:bool,can_open:bool,claimed:array<int,string>}
     */
    public function chestState(int $characterId, string $entityType, $unlocked = null, $total = null, $db = null): array
    {
        $db       = $db ?? db_connect();
        $unlocked = (int) ($unlocked ?? $this->count($characterId, $entityType));
        $total    = (int) ($total ?? $unlocked);

        $claimedRows = $db->table('character_collection_chests')
            ->select('milestone, claimed_at')
            ->where('character_id', $characterId)
            ->where('entity_type', $entityType)
            ->orderBy('milestone', 'ASC')
            ->get()->getResult();

        $claimed    = [];
        $maxClaimed = 0;
        foreach ($claimedRows as $row) {
            $claimed[(int) $row->milestone] = (string) $row->claimed_at;
            $maxClaimed = max($maxClaimed, (int) $row->milestone);
        }

        $reachable = intdiv($unlocked, self::CHEST_STEP) * self::CHEST_STEP;
        $pending   = $reachable >= self::CHEST_STEP && $maxClaimed < $reachable;

        if ($pending) {
            $inStep   = self::CHEST_STEP;
            $goal     = $reachable;
            $nextGoal = $reachable;
        } else {
            $goal     = $maxClaimed;
            $nextGoal = max(self::CHEST_STEP, $maxClaimed + self::CHEST_STEP);
            $inStep   = max(0, min(self::CHEST_STEP, $unlocked - $goal));
        }

        return [
            'unlocked'       => $unlocked,
            'total'          => $total,
            'step'           => self::CHEST_STEP,
            'in_step'        => $inStep,
            'percent'        => (int) round($inStep / self::CHEST_STEP * 100),
            'milestone'      => $goal,
            'next_milestone' => $nextGoal,
            'to_next'        => max(0, $nextGoal - $unlocked),
            'claimable'      => $pending,
            'can_open'       => $unlocked >= self::CHEST_STEP,
            'claimed'        => $claimed,
        ];
    }

    /**
     * Состав награды сундука прогресса: золото + изумруды + один случайный ключ.
     *
     * @return array{gold:int,diamonds:int,key:string,keys:int}
     */
    public function rollChestReward(int $milestone): array
    {
        $keys = ['bronze', 'silver', 'gold'];

        return [
            'gold'     => 250 + $milestone * 10,
            'diamonds' => max(1, intdiv($milestone, 10)),
            'key'      => $keys[random_int(0, count($keys) - 1)],
            'keys'     => 1,
        ];
    }

    /** Ближайший неполученный доступный порог (0 — открывать нечего). */
    public function nextClaimableMilestone(int $characterId, string $entityType, $db): int
    {
        $unlocked = (int) $db->table('character_collections')
            ->where('character_id', $characterId)
            ->where('entity_type', $entityType)
            ->countAllResults();

        $reachable = intdiv($unlocked, self::CHEST_STEP) * self::CHEST_STEP;
        if ($reachable < self::CHEST_STEP) {
            return 0;
        }

        $row        = $db->table('character_collection_chests')
            ->selectMax('milestone')
            ->where('character_id', $characterId)
            ->where('entity_type', $entityType)
            ->get()->getRow();
        $maxClaimed = (int) ($row->milestone ?? 0);

        return $maxClaimed < $reachable ? $reachable : 0;
    }

    /** Код косметики по пути файла (для выдачи косметики в игровых событиях). */
    public function cosmeticCodeByPath(string $type, string $path, $db = null): ?string
    {
        $row = ($db ?? db_connect())->table('character_cosmetics')
            ->where('character_id', null)
            ->where('type', $type)
            ->where('image_path', $path)
            ->get()->getRow();

        return $row ? (string) $row->code : null;
    }
}

