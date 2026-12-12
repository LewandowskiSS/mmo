<?php

namespace App\Libraries;

use App\Config\ItemLevels;
use App\Models\ItemModel;
use App\Libraries\UsernameColour;

class ChatService
{
    public const CHANNELS = ['global', 'trade', 'support'];
    public const MAX_ITEMS_PER_MSG = 3;
    public const COOLDOWN = 2;
    public const ITEM_META_TTL = 600;
    public const ITEM_CARD_TTL = 60;
    public const REPORT_REASONS = ['spam', 'insult', 'scam', 'ad', 'other'];
    public const ADMIN_LEVEL = 1000;
    public const REPORT_COOLDOWN = 10;

    public const RARITY_HEX = [
        'common'    => '#cbd5e1',
        'uncommon'  => '#86efac',
        'rare'      => '#7dd3fc',
        'elite'     => '#9146ff',
        'epic'      => '#ff69ff',
        'legendary' => '#fbbf24',
        'celestial' => '#b1eb34',
        'exotic'    => '#b1eb34',
        'mythic'    => '#ff9e00',
        'ancient'   => '#ff007b',
    ];

    public static function redis()
    {
        try {
            $redis = new \Redis();
            $redis->connect('127.0.1.22', 6379);
            return $redis;
        } catch (\Exception $e) {
            return null;
        }
    }

    public static function isValidChannel(string $channel): bool
    {
        return in_array($channel, self::CHANNELS, true);
    }

    public static function getMessages(string $channel, int $afterId = 0): array
    {
        if (!self::isValidChannel($channel)) return [];
        $redis = self::redis();
        $key = "chat:recent:$channel";
        $cached = $redis ? $redis->lRange($key, 0, -1) : [];

        if (empty($cached)) {
            $db = \Config\Database::connect();
            $rows = $db->table('chat_messages m')
                ->select('m.*, c.name as character_name, c.profile_avatar')
                ->join('characters c', 'c.id = m.character_id')
                ->where('m.channel', $channel)
                ->where('m.is_deleted', 0)
                ->orderBy('m.id', 'DESC')
                ->limit(50)
                ->get()->getResultArray();

            $processed = [];
            foreach ($rows as $row) {
                $dto = self::buildDto($row);
                $processed[] = $dto;
                if ($redis) $redis->rPush($key, json_encode($dto));
            }
            if ($redis) $redis->expire($key, 3600);
            $cached = array_map('json_encode', $processed);
        }

        $out = [];
        foreach ($cached as $json) {
            $dto = json_decode($json, true);
            if ($dto && (int)$dto['id'] > $afterId) $out[] = $dto;
        }
        return array_reverse($out);
    }

    public static function sendMessage(int $characterId, string $channel, string $message): array
    {
        if (!self::isValidChannel($channel)) {
            throw new \Exception('Неверный канал');
        }

        $message = trim(strip_tags($message));
        $len = mb_strlen($message);
        if ($len < 1 || $len > 280) {
            throw new \Exception('Сообщение должно быть от 1 до 280 символов');
        }

        $redis = self::redis();
        if ($redis) {
            $cdKey = "chat:cd:$characterId";
            if ($redis->get($cdKey)) {
                throw new \Exception('Подождите перед отправкой следующего сообщения');
            }
        }

        $db = \Config\Database::connect();
        $character = $db->table('characters')
            ->select('name, profile_avatar')
            ->where('id', $characterId)
            ->get()->getRowArray();

        if (!$character) {
            throw new \Exception('Персонаж не найден');
        }

        $msgData = [
            'channel'        => $channel,
            'character_id'   => $characterId,
            'message'        => $message,
            'created_at'     => date('Y-m-d H:i:s'),
        ];

        $db->table('chat_messages')->insert($msgData);
        $msgId = $db->insertID();

        $dto = self::buildDto([
            'id'             => $msgId,
            'channel'        => $channel,
            'character_id'   => $characterId,
            'character_name' => $character['name'],
            'profile_avatar' => $character['profile_avatar'],
            'message'        => $message,
            'created_at'     => $msgData['created_at'],
        ]);

        if ($redis) {
            $listKey = "chat:recent:$channel";
            $redis->lPush($listKey, json_encode($dto));
            $redis->lTrim($listKey, 0, 49);
            $redis->setex("chat:cd:$characterId", self::COOLDOWN, 1);
        }

        return $dto;
    }

    private static function buildDto(array $msg): array
    {
        $characterId = (int)$msg['character_id'];
        $styleData = UsernameColour::activeStyle($characterId);

        return [
            'id'             => (int)$msg['id'],
            'channel'        => $msg['channel'],
            'character_id'   => $characterId,
            'character_name' => $msg['character_name'],
            'profile_avatar' => $msg['profile_avatar'],
            'name_style'     => $styleData['style'] ?? '',
            'name_class'     => $styleData['class'] ?? '',
            'message'        => $msg['message'],
            'items_meta'     => self::enrichItemTags($msg['message']),
            'created_at'     => $msg['created_at'],
        ];
    }

    private static function enrichItemTags(string $text): array
    {
        $meta = [];
        if (preg_match_all('/\[item:(\d+)\]/', $text, $matches)) {
            $ids = array_slice(array_unique($matches[1]), 0, self::MAX_ITEMS_PER_MSG);
            $redis = self::redis();

            foreach ($ids as $id) {
                $itemKey = "item:meta:$id";
                $cached = $redis ? $redis->get($itemKey) : null;

                if ($cached) {
                    $meta[$id] = json_decode($cached, true);
                    continue;
                }

                $db = \Config\Database::connect();
                $item = $db->table('items')->where('id', $id)->get()->getRowArray();

                if ($item) {
                    $iconSrc = game_icon_src($item['emoji'], $item['type']);
                    if ($iconSrc === '' && $item['type'] === 'material') {
                        $iconSrc = '/img/ores/copper_ore.png';
                    }

                    $data = [
                        'id'     => (int)$item['id'],
                        'name'   => $item['name'],
                        'icon'   => $iconSrc,
                        'rarity' => $item['rarity'],
                        'type'   => $item['type'],
                        'value'  => (int)$item['value'],
                        'stat'   => $item['stat'],
                        'desc'   => $item['description'],
                        'hex'    => self::RARITY_HEX[$item['rarity']] ?? '#cbd5e1'
                    ];
                    $meta[$id] = $data;
                    if ($redis) {
                        $redis->setex($itemKey, self::ITEM_META_TTL, json_encode($data));
                    }
                }
            }
        }
        return $meta;
    }

    // ---------------------------------------------------------------------
    // Карточка предмета для чата (GET /chat/item/{id})
    // ---------------------------------------------------------------------

    /**
     * Данные карточки осмотра предмета в чате.
     *
     * Общие поля (имя/статы/редкость/цена/оборот) кешируются в Redis на 60 с,
     * персональные (наличие у игрока и в его коллекции) считаются отдельно и
     * не кешируются. `in_circulation` — суммарное количество экземпляров на сервере
     * (инвентарь + хранилище + активные лоты рынка).
     *
     * @return array<string,mixed>|null
     */
    public static function itemCard(int $itemId, int $characterId = 0): ?array
    {
        if ($itemId < 1) {
            return null;
        }

        $redis    = self::redis();
        $cacheKey = "chat:item_card:$itemId";
        $common   = $redis ? json_decode((string) $redis->get($cacheKey), true) : null;

        if (! is_array($common) || empty($common['id'])) {
            $common = self::buildItemCardCommon($itemId);
            if ($common === null) {
                return null;
            }
            if ($redis) {
                $redis->setex($cacheKey, self::ITEM_CARD_TTL, json_encode($common));
            }
        }

        $db    = \Config\Database::connect();
        $owned = 0;

        if ($characterId > 0) {
            $owned = (int) ($db->table('inventory')
                ->selectSum('quantity', 'total')
                ->where('character_id', $characterId)
                ->where('item_id', $itemId)
                ->get()->getRowArray()['total'] ?? 0);
        }

        $inCollection = false;
        if ($characterId > 0) {
            $inCollection = (new CollectionService())->has($characterId, CollectionService::TYPE_ITEM, $itemId);
        }

        $common['owned_count']   = $owned;
        $common['in_collection'] = $inCollection;

        return $common;
    }

    /** Общие (не зависящие от игрока) поля карточки предмета. */
    private static function buildItemCardCommon(int $itemId): ?array
    {
        $db = \Config\Database::connect();

        $item = $db->table('items')->where('id', $itemId)->get()->getRowArray();
        if (! $item) {
            return null;
        }

        $inInventory = (int) ($db->table('inventory')
            ->selectSum('quantity', 'total')
            ->where('item_id', $itemId)
            ->get()->getRowArray()['total'] ?? 0);
        $inStorage = (int) ($db->table('storage')
            ->selectSum('quantity', 'total')
            ->where('item_id', $itemId)
            ->get()->getRowArray()['total'] ?? 0);
        $onMarket = (int) ($db->table('market_listings')
            ->selectSum('quantity', 'total')
            ->where('item_id', $itemId)
            ->where('status', 'active')
            ->get()->getRowArray()['total'] ?? 0);

        $icon = game_icon_src($item['emoji'], $item['type']);
        if ($icon === '' && $item['type'] === 'material') {
            $icon = '/img/ores/copper_ore.png';
        }

        $rarity = (string) ($item['rarity'] ?? 'common');
        $type   = (string) ($item['type'] ?? '');

        return [
            'id'             => (int) $item['id'],
            'name'           => (string) $item['name'],
            'icon'           => $icon,
            'type'           => $type,
            'type_name'      => ItemModel::TYPE_NAMES[$type] ?? $type,
            'rarity'         => $rarity,
            'hex'            => self::RARITY_HEX[$rarity] ?? '#cbd5e1',
            'stat'           => (string) ($item['stat'] ?? ''),
            'value'          => (int) ($item['value'] ?? 0),
            'price'          => (int) ($item['price'] ?? 0),
            'level'          => (int) ($item['required_level'] ?? 0),
            'desc'           => (string) ($item['description'] ?? ''),
            'slot'           => ItemLevels::slotFor($type),
            'stats'          => self::itemStats($item),
            'in_circulation' => $inInventory + $inStorage + $onMarket,
        ];
    }

    /**
     * Список характеристик для блока «Характеристики» карточки.
     *
     * Бонусы к прогулке считаются как вклад ИМЕННО этого предмета в
     * `Game::travelBonuses()`: опыт `0.03×ур`, золото `0.02×ур`, редкость
     * `0.015×ур` (+ амулет `0.02×ур`), с теми же потолками 30/30/15.
     *
     * @return array<int,array{label:string,value:string}>
     */
    private static function itemStats(array $item): array
    {
        $type   = (string) ($item['type'] ?? '');
        $value  = (int) ($item['value'] ?? 0);
        $stat   = (string) ($item['stat'] ?? '');
        $level  = (int) ($item['required_level'] ?? 0);
        $out    = [];

        $statLabels = [
            'attack'  => 'Атака',
            'defense' => 'Защита',
            'hp'      => 'Здоровье',
            'energy'  => 'Энергия',
        ];

        if (isset($statLabels[$stat]) && $value > 0) {
            $out[] = ['label' => $statLabels[$stat], 'value' => '+' . $value];
        }

        if (in_array($type, ItemModel::EQUIP_TYPES, true)) {
            foreach (self::gearBonuses($type, $level) as $label => $pct) {
                if ($pct > 0) {
                    $out[] = ['label' => 'К прогулке: ' . $label, 'value' => '+' . $pct . '%'];
                }
            }
        }

        return $out;
    }

    /**
     * Вклад предмета в бонусы прогулки (проценты, коэффициенты `Game::travelBonuses()`).
     *
     * @return array<string,int>
     */
    private static function gearBonuses(string $type, int $level): array
    {
        if ($level < 1) {
            return [];
        }

        $out = [
            'Опыт'     => min(30, (int) floor($level * 0.03)),
            'Золото'   => min(30, (int) floor($level * 0.02)),
            'Редкость' => min(15, (int) floor($level * 0.015) + ($type === 'amulet' ? (int) floor($level * 0.02) : 0)),
        ];

        return $out;
    }

    public static function myItems(int $characterId): array
    {
        $db = \Config\Database::connect();
        $rows = $db->table('inventory i')
            ->select('i.item_id, i.quantity, i.equipped, it.name, it.emoji, it.type, it.rarity')
            ->join('items it', 'it.id = i.item_id')
            ->where('i.character_id', $characterId)
            ->orderBy('i.equipped', 'DESC')
            ->orderBy('it.name', 'ASC')
            ->get()->getResultArray();

        $grouped = [];
        foreach ($rows as $r) {
            $id = (int)$r['item_id'];
            if (!isset($grouped[$id])) {
                $grouped[$id] = [
                    'id'       => $id,
                    'name'     => $r['name'],
                    'icon'     => game_icon_src($r['emoji'], $r['type']),
                    'rarity'   => $r['rarity'],
                    'hex'      => self::RARITY_HEX[$r['rarity']] ?? '#cbd5e1',
                    'qty'      => 0,
                    'equipped' => 0
                ];
            }
            $grouped[$id]['qty'] += (int)$r['quantity'];
            if ((int)$r['equipped'] > 0) $grouped[$id]['equipped'] = 1;
        }

        $out = array_values($grouped);
        usort($out, function($a, $b) {
            if ($a['equipped'] !== $b['equipped']) return $b['equipped'] <=> $a['equipped'];
            return strcmp($a['name'], $b['name']);
        });

        return $out;
    }

    // ---------------------------------------------------------------------
    // Карточка игрока (GET /chat/player/{id})
    // ---------------------------------------------------------------------

    /**
     * Данные автора сообщения для карточки «Игрок».
     *
     * @return array<string,mixed>|null
     */
    public static function playerCard(int $targetId, int $viewerId = 0): ?array
    {
        if ($targetId < 1) {
            return null;
        }

        $db   = \Config\Database::connect();
        $char = $db->table('characters')
            ->select('id, name, tag, level, profile_avatar, profile_bg')
            ->where('id', $targetId)
            ->get()->getRowArray();

        if (! $char) {
            return null;
        }

        $styleData = UsernameColour::activeStyle($targetId);
        $avatar    = Cosmetics::avatarPath($char['profile_avatar'] ?? null);
        $bg        = Cosmetics::backgroundPath($char['profile_bg'] ?? null);

        return [
            'id'          => (int) $char['id'],
            'name'        => (string) $char['name'],
            'tag'         => str_pad((string) ($char['tag'] ?? '0000'), 4, '0', STR_PAD_LEFT),
            'level'       => (int) ($char['level'] ?? 1),
            'avatar'      => '/' . ltrim($avatar, '/'),
            'bg'          => '/' . ltrim($bg, '/'),
            'name_style'  => $styleData['style'] ?? '',
            'name_class'  => $styleData['class'] ?? '',
            'is_self'     => $viewerId > 0 && $viewerId === (int) $char['id'],
            'profile_url' => '/view/' . (int) $char['id'],
        ];
    }

    // ---------------------------------------------------------------------
    // Жалобы и удаление сообщений
    // ---------------------------------------------------------------------

    /**
     * Жалоба на сообщение (защита от повторов: проверка + UNIQUE-индекс + Redis-кулдаун).
     */
    public static function reportMessage(int $reporterId, int $messageId, string $reason): array
    {
        if ($reporterId < 1 || $messageId < 1) {
            throw new \Exception('Неверное сообщение для жалобы');
        }

        if (! in_array($reason, self::REPORT_REASONS, true)) {
            $reason = 'other';
        }

        $db  = \Config\Database::connect();
        $msg = $db->table('chat_messages')->where('id', $messageId)->get()->getRowArray();
        if (! $msg) {
            throw new \Exception('Сообщение не найдено');
        }

        $authorId = (int) $msg['character_id'];
        if ($authorId === $reporterId) {
            throw new \Exception('Нельзя пожаловаться на собственное сообщение');
        }

        $already = $db->table('chat_reports')
            ->where('message_id', $messageId)
            ->where('reporter_id', $reporterId)
            ->countAllResults() > 0;
        if ($already) {
            throw new \Exception('Вы уже пожаловались на это сообщение');
        }

        $redis = self::redis();
        if ($redis) {
            $cdKey = "chat:report:cd:{$reporterId}";
            if ($redis->get($cdKey)) {
                throw new \Exception('Слишком частые жалобы, подождите');
            }
        }

        $ok = $db->table('chat_reports')->insert([
            'message_id'  => $messageId,
            'channel'     => (string) ($msg['channel'] ?? ''),
            'reporter_id' => $reporterId,
            'reported_id' => $authorId,
            'reason'      => $reason,
            'status'      => 'pending',
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        if (! $ok) {
            throw new \Exception('Не удалось отправить жалобу');
        }

        if ($redis) {
            $redis->setex("chat:report:cd:{$reporterId}", self::REPORT_COOLDOWN, 1);
        }

        return ['message' => 'Жалоба отправлена модерации', 'message_id' => $messageId];
    }

    /**
     * Логическое удаление сообщения автором или администратором (`is_deleted = 1`).
     * Физического DELETE нет: строка остаётся, факт пишется в `chat_deletions`.
     */
    public static function deleteMessage(int $actorId, int $messageId): array
    {
        if ($actorId < 1 || $messageId < 1) {
            throw new \Exception('Неверное сообщение');
        }

        $db  = \Config\Database::connect();
        $msg = $db->table('chat_messages')->where('id', $messageId)->get()->getRowArray();
        if (! $msg) {
            throw new \Exception('Сообщение не найдено');
        }

        $channel  = (string) ($msg['channel'] ?? '');
        $authorId = (int) ($msg['character_id'] ?? 0);

        if ((int) ($msg['is_deleted'] ?? 0) === 1) {
            throw new \Exception('Сообщение уже удалено');
        }

        if ($actorId !== $authorId && ! self::isAdmin($actorId)) {
            throw new \Exception('Нет прав для удаления этого сообщения');
        }

        $db->table('chat_messages')->where('id', $messageId)->update(['is_deleted' => 1]);

        $db->table('chat_deletions')->insert([
            'message_id' => $messageId,
            'channel'    => $channel,
            'author_id'  => $authorId,
            'deleted_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        self::invalidateChannel($channel);

        return [
            'message'    => 'Сообщение удалено',
            'message_id' => $messageId,
            'channel'    => $channel,
        ];
    }

    /** Администратор? Роли в `characters` нет — читаем `is_admin`, если колонка появится. */
    public static function isAdmin(int $characterId): bool
    {
        if ($characterId < 1) {
            return false;
        }

        $db = \Config\Database::connect();
        if (! $db->fieldExists('is_admin', 'characters')) {
            return false;
        }

        $row = $db->table('characters')->select('is_admin')->where('id', $characterId)->get()->getRowArray();

        return (int) ($row['is_admin'] ?? 0) === 1;
    }

    /** Сброс кеша канала в Redis (после удаления сообщения). */
    public static function invalidateChannel(string $channel): void
    {
        $redis = self::redis();
        if (! $redis || ! self::isValidChannel($channel)) {
            return;
        }

        $redis->del("chat:recent:$channel");
    }
}
