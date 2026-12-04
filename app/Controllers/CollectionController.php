<?php

namespace App\Controllers;

use App\Config\ItemLevels;
use App\Libraries\CollectionService;
use App\Libraries\Cosmetics;
use App\Models\CharacterModel;
use App\Models\ItemModel;

/**
 * Коллекции персонажа (/collections): предметы, фоны и аватары.
 *
 * Собранные позиции фиксируются в `character_collections` (CollectionService),
 * наградные сундуки за каждые 30 уникальных открытий — в
 * `character_collection_chests` (выдаются один раз на порог).
 */
class CollectionController extends Game
{
    private const RARITY_NAMES = [
        'common' => 'Обычный', 'uncommon' => 'Необычный', 'rare' => 'Редкий',
        'elite' => 'Элитный', 'epic' => 'Эпический', 'legendary' => 'Легендарный',
        'celestial' => 'Небесный', 'exotic' => 'Экзотический', 'mythic' => 'Мифический',
        'ancient' => 'Древний',
    ];

    private const RARITY_CLASS = [
        'common' => 'rarity-common', 'uncommon' => 'rarity-uncommon', 'rare' => 'rarity-rare',
        'elite' => 'rarity-elite', 'epic' => 'rarity-epic', 'legendary' => 'rarity-legendary',
        'celestial' => 'rarity-celestial', 'exotic' => 'rarity-exotic', 'mythic' => 'rarity-mythic',
        'ancient' => 'rarity-ancient-textured',
    ];

    private const PER_PAGE = 24;

    /** Порядок вкладок: Аватары → Предметы → Фоны (как в SimpleMMO). */
    private const TABS_ORDER = ['avatars', 'items', 'backgrounds'];

    /** id текущего персонажа из сессии (0 — гость). */
    private function viewerId(): int
    {
        return (int) ($this->session->get('character_id') ?? 0);
    }

    /** GET /collections, GET /collections/{character_id}. */
    public function index(int $characterId = 0)
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return redirect()->to('/login');
        }

        $viewerId = (int) $me->id;
        $targetId = $characterId > 0 ? $characterId : $viewerId;

        $target = $targetId === $viewerId ? $me : (new CharacterModel())->find($targetId);
        if (! $target) {
            return redirect()->to('/collections');
        }

        $tab = (string) ($this->request->getGet('tab') ?? 'items');
        if (! in_array($tab, ['items', 'backgrounds', 'avatars'], true)) {
            $tab = 'items';
        }

        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));
        $search = trim((string) ($this->request->getGet('q') ?? ''));
        $filter = (string) ($this->request->getGet('filter') ?? 'all');
        if (! in_array($filter, ['all', 'owned', 'missing'], true)) {
            $filter = 'all';
        }

        $seed = $this->buildSeed((int) $target->id, $tab, $page, $search, $filter);

        return view('game/collections', [
            'character'   => $me,
            'target'      => $target,
            'isOwn'       => $targetId === $viewerId,
            'tab'         => $tab,
            'seed'        => $seed,
        ]);
    }

    /** GET /collections/data — JSON для переключения вкладок/поиска без перезагрузки. */
    public function data()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $targetId = (int) ($this->request->getGet('character_id') ?? 0);
        $target   = $targetId > 0 ? (new CharacterModel())->find($targetId) : null;
        $targetId = $target ? (int) $target->id : (int) $me->id;

        $tab = (string) ($this->request->getGet('tab') ?? 'items');
        if (! in_array($tab, ['items', 'backgrounds', 'avatars'], true)) {
            $tab = 'items';
        }
        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));
        $search = trim((string) ($this->request->getGet('q') ?? ''));
        $filter = (string) ($this->request->getGet('filter') ?? 'all');
        if (! in_array($filter, ['all', 'owned', 'missing'], true)) {
            $filter = 'all';
        }

        return $this->response->setJSON([
            'success' => true,
            'is_own'  => $targetId === (int) $me->id,
            'data'    => $this->buildSeed($targetId, $tab, $page, $search, $filter),
        ]);
    }

    /** Полный срез страницы: счётчики вкладок, сундуки, карточки текущей вкладки. */
    private function buildSeed(int $targetId, string $tab, int $page, string $search, string $filter): array
    {
        $service = new CollectionService();
        $db      = db_connect();

        $itemTotal = (int) $db->table('items')->countAllResults();
        $itemOwned = $service->count($targetId, CollectionService::TYPE_ITEM);

        $bgRows  = $db->table('character_cosmetics')->where('character_id', null)->where('type', 'background')->get()->getResult();
        $avRows  = $db->table('character_cosmetics')->where('character_id', null)->where('type', 'avatar')->get()->getResult();
        $bgOwned = $this->countOwnedCosmetics($targetId, 'background', $bgRows);
        $avOwned = $this->countOwnedCosmetics($targetId, 'avatar', $avRows);

        $tabs = [
            'avatars'     => ['label' => 'Аватары', 'owned' => $avOwned, 'total' => count($avRows)],
            'items'       => ['label' => 'Предметы', 'owned' => $itemOwned, 'total' => $itemTotal],
            'backgrounds' => ['label' => 'Фоны', 'owned' => $bgOwned, 'total' => count($bgRows)],
        ];

        $entity = $tab === 'backgrounds' ? CollectionService::TYPE_BACKGROUND
            : ($tab === 'avatars' ? CollectionService::TYPE_AVATAR : CollectionService::TYPE_ITEM);
        $ownedCount = $tabs[$tab]['owned'];
        $totalCount = $tabs[$tab]['total'];

        $chests = [
            'items'       => $service->chestState($targetId, CollectionService::TYPE_ITEM, $itemOwned, $itemTotal, $db),
            'backgrounds' => $service->chestState($targetId, CollectionService::TYPE_BACKGROUND, $bgOwned, count($bgRows), $db),
            'avatars'     => $service->chestState($targetId, CollectionService::TYPE_AVATAR, $avOwned, count($avRows), $db),
        ];

        $list = $tab === 'items'
            ? $this->itemCards($targetId, $page, $search, $filter)
            : $this->cosmeticCards($targetId, $tab, $search, $filter);

        $character  = (new CharacterModel())->find($targetId);
        $avatarPath = Cosmetics::avatarPath($character->profile_avatar ?? null);

        return [
            'character_id' => $targetId,
            'is_own'       => $targetId === $this->viewerId(),
            'back_url'     => $targetId === $this->viewerId() ? '/collections' : '/collections/' . $targetId,
            'avatar_url'   => base_url(Cosmetics::avatarPath($avatarPath)),
            'tab'          => $tab,
            'tabs'         => $tabs,
            'tabs_order'   => self::TABS_ORDER,
            'entity'       => $entity,
            'total'        => ['owned' => $ownedCount, 'total' => $totalCount, 'percent' => $totalCount > 0 ? (int) round($ownedCount / $totalCount * 100) : 0],
            'chest'        => $chests[$tab],
            'chests'       => $chests,
            'cards'        => $list['cards'],
            'page'         => $list['page'],
            'per_page'     => $list['per_page'],
            'total_pages'  => $list['total_pages'],
            'filtered'     => $list['filtered'],
            'q'            => $search,
            'filter'       => $filter,
            'rarity_names' => self::RARITY_NAMES,
            'rarity_class' => self::RARITY_CLASS,
        ];
    }

    /** Сколько косметики каталога открыто (по entity_id из character_collections). */
    private function countOwnedCosmetics(int $targetId, string $type, array $rows): int
    {
        if ($rows === []) {
            return 0;
        }
        $ids = array_map(static fn ($r) => (int) $r->id, $rows);
        $owned = db_connect()->table('character_collections')
            ->select('entity_id')
            ->where('character_id', $targetId)
            ->where('entity_type', $type)
            ->whereIn('entity_id', $ids)
            ->get()->getResult();

        $unique = [];
        foreach ($owned as $row) {
            $unique[(int) $row->entity_id] = true;
        }

        return count($unique);
    }

    /** Карточки предметов: серверный поиск/фильтр/пагинация. */
    private function itemCards(int $targetId, int $page, string $search, string $filter): array
    {
        $db      = db_connect();
        $ownedIds = array_map('intval', array_column(
            $db->table('character_collections')->select('entity_id')
                ->where('character_id', $targetId)->where('entity_type', 'item')
                ->get()->getResultArray(), 'entity_id'
        ));
        $owned = array_flip($ownedIds);

        $applyFilters = static function ($builder) use ($search, $filter, $ownedIds) {
            if ($search !== '') {
                $builder->like('name', $search);
            }
            if ($filter === 'owned') {
                $builder->whereIn('id', $ownedIds === [] ? [0] : $ownedIds);
            } elseif ($filter === 'missing' && $ownedIds !== []) {
                $builder->whereNotIn('id', $ownedIds);
            }

            return $builder;
        };

        $filtered   = (int) $applyFilters($db->table('items'))->countAllResults();
        $totalPages = max(1, (int) ceil($filtered / self::PER_PAGE));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * self::PER_PAGE;

        $builder = $applyFilters($db->table('items')
            ->select('id, name, type, rarity, emoji, required_level, value, price, description'));
        $rows = $builder->orderBy('required_level', 'ASC')->orderBy('name', 'ASC')
            ->limit(self::PER_PAGE, $offset)->get()->getResult();

        $cards = [];
        foreach ($rows as $row) {
            $type   = (string) $row->type;
            $rarity = (string) ($row->rarity ?: 'common');
            $icon   = (string) game_icon_src((string) $row->emoji, $type);

            $cards[] = [
                'entity_type'  => 'item',
                'entity_id'    => (int) $row->id,
                'name'         => (string) $row->name,
                'type'         => $type,
                'type_name'    => ItemModel::TYPE_NAMES[$type] ?? $type,
                'rarity'       => $rarity,
                'rarity_name'  => self::RARITY_NAMES[$rarity] ?? $rarity,
                'rarity_class' => self::RARITY_CLASS[$rarity] ?? 'rarity-common',
                'emoji'        => (string) $row->emoji,
                'icon'         => $icon !== '' ? $icon : '/img/misc/bag.png',
                'level'        => (int) ($row->required_level ?? 0),
                'value'        => (int) ($row->value ?? 0),
                'npc_price'    => (int) ($row->price ?? 0),
                'description'  => (string) ($row->description ?? ''),
                'owned'        => isset($owned[(int) $row->id]),
                'is_cosmetic'  => false,
                'code'         => '',
                'url'          => base_url('item/inspect/' . (int) $row->id),
                'set_type'     => '',
            ];
        }

        return [
            'cards'       => $cards,
            'page'        => $page,
            'per_page'    => self::PER_PAGE,
            'total_pages' => $totalPages,
            'filtered'    => $filtered,
        ];
    }

    /** Карточки фонов/аватаров из каталога `character_cosmetics`. */
    private function cosmeticCards(int $targetId, string $tab, string $search, string $filter): array
    {
        $type = $tab === 'avatars' ? 'avatar' : 'background';
        $rows = db_connect()->table('character_cosmetics')
            ->where('character_id', null)
            ->where('type', $type)
            ->orderBy('id', 'ASC')
            ->get()->getResult();

        $character  = (new CharacterModel())->find($targetId);
        $activePath = $type === 'avatar'
            ? Cosmetics::avatarPath($character->profile_avatar ?? null)
            : Cosmetics::backgroundPath($character->profile_bg ?? null);

        $owned = array_flip(array_map('intval', array_column(
            db_connect()->table('character_collections')->select('entity_id')
                ->where('character_id', $targetId)->where('entity_type', $type)
                ->get()->getResultArray(), 'entity_id'
        )));

        $cards = [];
        foreach ($rows as $row) {
            $isOwned = isset($owned[(int) $row->id]);
            if (($filter === 'owned' && ! $isOwned) || ($filter === 'missing' && $isOwned)) {
                continue;
            }
            if ($search !== '' && mb_stripos((string) $row->name, $search) === false) {
                continue;
            }

            $rarity  = (string) ($row->rarity ?: 'common');
            $cards[] = [
                'entity_type'  => $type,
                'entity_id'    => (int) $row->id,
                'name'         => (string) $row->name,
                'type'         => $type,
                'type_name'    => $type === 'avatar' ? 'Аватар' : 'Фон',
                'rarity'       => $rarity,
                'rarity_name'  => self::RARITY_NAMES[$rarity] ?? $rarity,
                'rarity_class' => self::RARITY_CLASS[$rarity] ?? 'rarity-common',
                'emoji'        => '',
                'icon'         => base_url((string) $row->image_path),
                'path'         => (string) $row->image_path,
                'level'        => 0,
                'value'        => (int) ($row->value ?? 0),
                'npc_price'    => 0,
                'description'  => $type === 'avatar' ? 'Пиксельный аватар профиля.' : 'Фон профиля и мини-карточки в сайдбаре.',
                'owned'        => $isOwned,
                'active'       => (string) $row->image_path === $activePath,
                'is_cosmetic'  => true,
                'code'         => (string) $row->code,
                'url'          => '',
                'set_type'     => $type,
            ];
        }

        return [
            'cards'       => $cards,
            'page'        => 1,
            'per_page'    => count($cards),
            'total_pages' => 1,
            'filtered'    => count($cards),
        ];
    }

    /**
     * POST /collections/claim-chest — открыть наградной сундук за 30 уникальных открытий.
     * Транзакция + `FOR UPDATE` на строке персонажа исключают повторную выдачу.
     */
    public function claimChest()
    {
        $me = $this->currentCharacter();
        if (! $me) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $tab  = (string) ($this->request->getPost('tab') ?? 'items');
        $type = $tab === 'backgrounds' ? CollectionService::TYPE_BACKGROUND
            : ($tab === 'avatars' ? CollectionService::TYPE_AVATAR : CollectionService::TYPE_ITEM);

        $service = new CollectionService();
        $db      = db_connect();
        $db->transBegin();

        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $me->id])->getRow();
            if (! $locked) {
                throw new \RuntimeException('Character not found');
            }

            $milestone = $service->nextClaimableMilestone((int) $locked->id, $type, $db);
            if ($milestone === 0) {
                $db->transRollback();

                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Сундук ещё не готов: соберите ' . CollectionService::CHEST_STEP . ' уникальных позиций в категории.',
                ]);
            }

            $reward   = $service->rollChestReward($milestone);
            $keyField = $reward['key'] . '_keys';

            $db->table('characters')->where('id', (int) $locked->id)->update([
                'gold'     => (int) $locked->gold + $reward['gold'],
                'diamonds' => (int) $locked->diamonds + $reward['diamonds'],
                $keyField  => (int) ($locked->{$keyField} ?? 0) + $reward['keys'],
            ]);

            $db->query(
                'INSERT IGNORE INTO character_collection_chests (character_id, entity_type, milestone, claimed_at) VALUES (?, ?, ?, ?)',
                [(int) $locked->id, $type, $milestone, date('Y-m-d H:i:s')]
            );
            if ($db->affectedRows() < 1) {
                $db->transRollback();

                return $this->response->setJSON(['success' => false, 'message' => 'Этот сундук уже открыт.']);
            }

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Chest claim failed');
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Collection chest failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['success' => false, 'message' => 'Не удалось открыть сундук']);
        }

        $labels = ['bronze' => 'Бронзовый ключ', 'silver' => 'Серебряный ключ', 'gold' => 'Золотой ключ'];
        $this->logEvent(
            (int) $me->id,
            'collection',
            'Сундук коллекции (' . $milestone . '): ' . $reward['gold'] . ' золота, ' . $reward['diamonds'] . ' изумрудов, ' . $labels[$reward['key']],
            'epic',
            '/img/misc/chest.png'
        );

        $fresh = (new CharacterModel())->find($me->id);
        $seed  = $this->buildSeed((int) $me->id, $tab, 1, '', 'all');

        return $this->response->setJSON([
            'success'   => true,
            'message'   => 'Сундук коллекции открыт! +' . $reward['gold'] . ' золота, +' . $reward['diamonds'] . ' изумрудов, ' . $labels[$reward['key']],
            'reward'    => $reward,
            'milestone' => $milestone,
            'chest'     => $seed['chest'],
            'tabs'      => $seed['tabs'],
            'state'     => $this->characterState($fresh),
        ]);
    }
}




