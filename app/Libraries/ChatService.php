<?php

namespace App\Libraries;

use App\Models\ItemModel;
use App\Libraries\UsernameColour;

class ChatService
{
    public const CHANNELS = ['global', 'trade', 'support'];
    public const MAX_ITEMS_PER_MSG = 3;
    public const COOLDOWN = 2;
    public const ITEM_META_TTL = 600;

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
}
