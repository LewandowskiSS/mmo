<?php

namespace App\Controllers;

use App\Config\ItemLevels;
use App\Models\CharacterModel;
use App\Models\ItemModel;

/**
 * Рынок игроков (P2P-торговля, модель SimpleMMO).
 *
 *  - /market             — хаб: «Ваш рынок», категории;
 *  - /market/listings    — витрина лотов с фильтрами и покупкой;
 *  - /market/my-listings — управление своими лотами (в т.ч. массовое снятие);
 *  - /market/history     — история сделок игрока;
 *  - /item/inspect/{id}  — инспекция предмета (+ график средних цен);
 *  - POST /market/{list,buy,cancel,cancel-bulk} и /inventory/toggle-lock.
 *
 * Все денежные и предметные операции — в транзакции с пессимистическими
 * блокировками (FOR UPDATE). Порядок блокировки персонажей детерминирован
 * (по возрастанию id) — исключает взаимную блокировку между продавцом и
 * покупателем. Цена лота фиксируется ЗА ЕДИНИЦУ.
 */
class MarketController extends Game
{
    // Комиссия при оплате с банковского счёта (2.5%).
    private const BANK_FEE_RATE = 0.025;
    // Максимум одновременных активных лотов на персонажа.
    private const MAX_ACTIVE_LISTINGS = 50;
    // Максимум предметов, выставляемых за один запрос (экипировка — по лоту на штуку).
    private const MAX_LIST_PER_REQUEST = 20;
    // Максимальная цена лота за 1 шт.
    private const MAX_PRICE = 1000000000000;
    // Лотов на страницу.
    private const PER_PAGE = 25;

    private const RARITIES = ['common', 'uncommon', 'rare', 'elite', 'epic', 'legendary', 'celestial', 'exotic', 'mythic', 'ancient'];

    private const RARITY_NAMES = [
        'common' => 'Обычный', 'uncommon' => 'Необычный', 'rare' => 'Редкий', 'elite' => 'Элитный',
        'epic' => 'Эпический', 'legendary' => 'Легендарный', 'celestial' => 'Небесный',
        'exotic' => 'Экзотический', 'mythic' => 'Мифический', 'ancient' => 'Древний',
    ];

    private const RARITY_CLASS = [
        'common' => 'rarity-common', 'uncommon' => 'rarity-uncommon', 'rare' => 'rarity-rare',
        'elite' => 'rarity-elite', 'epic' => 'rarity-epic', 'legendary' => 'rarity-legendary',
        'celestial' => 'rarity-celestial', 'exotic' => 'rarity-exotic', 'mythic' => 'rarity-mythic',
        'ancient' => 'rarity-ancient-textured',
    ];

    private const RARITY_HEX = [
        'common' => '#cbd5e1', 'uncommon' => '#86efac', 'rare' => '#7dd3fc', 'elite' => '#9146ff',
        'epic' => '#ff69ff', 'legendary' => '#fbbf24', 'celestial' => '#b1eb34',
        'exotic' => '#b1eb34', 'mythic' => '#ff9e00', 'ancient' => '#ff007b',
    ];

    /** Категории рынка: slug => [подпись, типы предметов]. Покрывают все типы items. */
    public const CATEGORIES = [
        'all'       => ['label' => 'Все предметы', 'types' => []],
        'weapons'   => ['label' => 'Оружие', 'types' => ['weapon']],
        'armor'     => ['label' => 'Броня', 'types' => ['armor', 'chestplate']],
        'helmets'   => ['label' => 'Шлемы', 'types' => ['helmet']],
        'boots'     => ['label' => 'Поножи/Сапоги', 'types' => ['boots', 'greaves', 'leggings']],
        'gauntlets' => ['label' => 'Перчатки', 'types' => ['gauntlet', 'gloves']],
        'shields'   => ['label' => 'Щиты', 'types' => ['shield']],
        'amulets'   => ['label' => 'Амулеты', 'types' => ['amulet']],
        'potions'   => ['label' => 'Зелья', 'types' => ['consumable']],
        'foods'     => ['label' => 'Еда', 'types' => ['consumable']],
        'materials' => ['label' => 'Материалы', 'types' => ['material', 'ore']],
        'specials'  => ['label' => 'Особое', 'types' => ['pickaxe', 'tool', 'pet']],
        'other'     => ['label' => 'Прочее', 'types' => ['chest']],
    ];

    // ---------- Хаб ----------

    public function index()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $db = db_connect();
        $cid = (int) $character->id;

        $activeListings = (int) $db->table('market_listings')
            ->where('seller_id', $cid)->where('status', 'active')->countAllResults();

        $soldCount = (int) $db->table('market_history')
            ->groupStart()->where('seller_id', $cid)->orWhere('buyer_id', $cid)->groupEnd()
            ->countAllResults();

        $typeCounts = [];
        foreach ($db->table('market_listings')
            ->select('items.type, COUNT(*) AS c')
            ->join('items', 'items.id = market_listings.item_id')
            ->where('market_listings.status', 'active')
            ->groupBy('items.type')
            ->get()->getResult() as $row) {
            $typeCounts[$row->type] = (int) $row->c;
        }

        $categories = [];
        foreach (self::CATEGORIES as $slug => $def) {
            $count = 0;
            if ($def['types'] === []) {
                $count = array_sum($typeCounts);
            } else {
                foreach ($def['types'] as $t) {
                    $count += $typeCounts[$t] ?? 0;
                }
            }
            $categories[] = ['slug' => $slug, 'label' => $def['label'], 'count' => $count];
        }

        return view('market/index', [
            'character'      => $character,
            'activeListings' => $activeListings,
            'soldCount'      => $soldCount,
            'categories'     => $categories,
        ]);
    }

    // ---------- Витрина ----------

    public function listings()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('market/listings', ['character' => $character] + $this->listingsData($character));
    }

    /** JSON-эндпоинт витрины: GET /market/listingsData (те же фильтры, что у страницы). */
    public function listingsDataJson()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        return $this->response->setJSON(['success' => true] + $this->listingsData($character)['payload']);
    }

    /**
     * Выборка витрины с фильтрами и пагинацией.
     *
     * @return array<string,mixed>
     */
    private function listingsData(object $character): array
    {
        $db     = db_connect();
        $filter = $this->readFilters();

        $countQuery = $db->table('market_listings')
            ->join('items', 'items.id = market_listings.item_id')
            ->where('market_listings.status', 'active');
        self::applyFiltersStatic($countQuery, $filter);
        $total = (int) $countQuery->countAllResults();

        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page       = (int) ($this->request->getGet('page') ?: 1);
        $page       = $page > 0 ? min($page, 10000) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * self::PER_PAGE;

        $builder = $db->table('market_listings')
            ->select('market_listings.*, items.name, items.type, items.stat, items.value, items.price AS npc_price,
                      items.emoji, items.rarity, items.required_level,
                      characters.name AS seller_name, characters.tag AS seller_tag')
            ->join('items', 'items.id = market_listings.item_id')
            ->join('characters', 'characters.id = market_listings.seller_id', 'left')
            ->where('market_listings.status', 'active');
        self::applyFiltersStatic($builder, $filter);
        $rows = $builder
            ->orderBy('market_listings.price', 'ASC')
            ->orderBy('market_listings.id', 'ASC')
            ->get(self::PER_PAGE, $offset)->getResult();

        $listings = [];
        foreach ($rows as $r) {
            $listings[] = $this->listingPayload($r, (int) $character->id);
        }

        $payload = [
            'listings'    => $listings,
            'page'        => $page,
            'per_page'    => self::PER_PAGE,
            'total_items' => $total,
            'total_pages' => $totalPages,
            'from'        => $total > 0 ? $offset + 1 : 0,
            'to'          => min($offset + self::PER_PAGE, $total),
            'fee_rate'    => self::BANK_FEE_RATE,
        ];

        return [
            'payload'     => $payload,
            'categories'  => self::CATEGORIES,
            'rarityNames' => self::RARITY_NAMES,
            'rarityClass' => self::RARITY_CLASS,
            'filters'     => $filter,
            'page'        => $page,
            'total'       => $total,
            'totalPages'  => $totalPages,
        ];
    }

    /** Общие фильтры витрины и «Моих лотов». */
    private function readFilters(): array
    {
        $get = fn ($k) => $this->request->getGet($k);

        $rarities = array_values(array_intersect((array) ($get('rarities') ?: []), self::RARITIES));
        $types    = array_values(array_filter(
            (array) ($get('types') ?: []),
            static fn ($t) => is_string($t) && isset(ItemModel::TYPE_NAMES[$t])
        ));
        $category = (string) ($get('category') ?: '');
        if (! isset(self::CATEGORIES[$category])) {
            $category = '';
        }

        return [
            'item_name' => trim((string) ($get('item_name') ?? '')),
            'rarities'  => $rarities,
            'types'     => $types,
            'category'  => $category,
            'level_min' => max(0, (int) ($get('level_min') ?: 0)),
            'level_max' => max(0, (int) ($get('level_max') ?: 0)),
            'price_min' => max(0, (int) ($get('price_min') ?: 0)),
            'price_max' => max(0, (int) ($get('price_max') ?: 0)),
            'item_id'   => max(0, (int) ($get('item_id') ?: 0)),
            'seller_id' => max(0, (int) ($get('seller_id') ?: 0)),
        ];
    }

    /** Наложение фильтров на Query Builder (статический — для замыканий). */
    private static function applyFiltersStatic($builder, array $f): void
    {
        if ($f['item_name'] !== '') {
            $builder->like('items.name', $f['item_name']);
        }
        if ($f['rarities'] !== []) {
            $builder->whereIn('items.rarity', $f['rarities']);
        }
        if ($f['types'] !== []) {
            $builder->whereIn('items.type', $f['types']);
        }
        if ($f['category'] !== '') {
            $catTypes = self::CATEGORIES[$f['category']]['types'];
            if ($catTypes !== []) {
                $builder->whereIn('items.type', $catTypes);
            }
        }
        if ($f['level_min'] > 0) {
            $builder->where('market_listings.item_level >=', $f['level_min']);
        }
        if ($f['level_max'] > 0) {
            $builder->where('market_listings.item_level <=', $f['level_max']);
        }
        if ($f['price_min'] > 0) {
            $builder->where('market_listings.price >=', $f['price_min']);
        }
        if ($f['price_max'] > 0) {
            $builder->where('market_listings.price <=', $f['price_max']);
        }
        if ($f['item_id'] > 0) {
            $builder->where('market_listings.item_id', $f['item_id']);
        }
        if ($f['seller_id'] > 0) {
            $builder->where('market_listings.seller_id', $f['seller_id']);
        }
    }

    /** Подготовка лота для Alpine (иконка, редкость, статы, продавец). */
    private function listingPayload(object $r, int $viewerId): array
    {
        $type   = (string) $r->type;
        $rarity = (string) ($r->rarity ?: 'common');
        $icon   = (string) game_icon_src((string) $r->emoji, $type);
        if ($icon === '' && in_array($type, ['material', 'ore'], true)) {
            $icon = '/img/ores/copper_ore.png';
        }

        $isInstance = ItemLevels::isInstanceType($type);
        $stat       = (string) $r->stat;
        $statLabel  = $isInstance ? ($stat === 'attack' ? 'АТК' : ($stat === 'defense' ? 'ЗАЩ' : '')) : '';

        return [
            'id'           => (int) $r->id,
            'item_id'      => (int) $r->item_id,
            'name'         => (string) $r->name,
            'type'         => $type,
            'type_name'    => ItemModel::TYPE_NAMES[$type] ?? $type,
            'rarity'       => $rarity,
            'rarity_name'  => self::RARITY_NAMES[$rarity] ?? $rarity,
            'rarity_class' => self::RARITY_CLASS[$rarity] ?? 'rarity-common',
            'rarity_hex'   => self::RARITY_HEX[$rarity] ?? '#cbd5e1',
            'icon'         => $icon,
            'emoji'        => (string) $r->emoji,
            'quantity'     => (int) $r->quantity,
            'price'        => (int) $r->price,
            'item_level'   => (int) ($r->item_level ?? 0),
            'npc_price'    => (int) ($r->npc_price ?? 0),
            'npc_sell_price' => $this->npcSellPrice($r),
            'value'        => (int) ($r->value ?? 0),
            'stat'         => $stat,
            'stat_label'   => $statLabel,
            'stat_value'   => $isInstance ? ((int) ($r->rolled_value ?? 0) ?: (int) $r->value) : (int) $r->value,
            'seller_id'    => (int) $r->seller_id,
            'seller_name'  => (string) ($r->seller_name ?? 'Неизвестный'),
            'seller_tag'   => (string) ($r->seller_tag ?? '0000'),
            'is_own'       => (int) $r->seller_id === $viewerId,
            'payout_to_bank' => (int) ($r->payout_to_bank ?? 0),
            'created_at'   => (string) $r->created_at,
            'created_ago'  => $this->ago($r->created_at),
        ];
    }

    /**
     * Цена продажи NPC для строки лота (та же формула, что в инвентаре):
     * экземпляры снаряжения/инструментов — по редкости и уровню экземпляра,
     * расходники/материалы — базовая `items.price`.
     */
    private function npcSellPrice(object $r): int
    {
        $type      = (string) $r->type;
        $basePrice = (int) ($r->npc_price ?? $r->price ?? 0);
        if (! ItemLevels::isInstanceType($type)) {
            return $basePrice;
        }
        $level = (int) ($r->item_level ?? 0) ?: (int) ($r->required_level ?? 0);

        return ItemLevels::calculateSellPrice((string) ($r->rarity ?: 'common'), $level);
    }

    /** Относительное время: «только что», «2 часа назад», «3 недели назад». */
    private function ago(?string $datetime): string
    {
        if (! $datetime) {
            return '';
        }
        $diff = max(0, time() - strtotime($datetime));
        if ($diff < 60) {
            return 'только что';
        }
        $units = [
            31536000 => ['год', 'года', 'лет'],
            2592000  => ['месяц', 'месяца', 'месяцев'],
            604800   => ['неделя', 'недели', 'недель'],
            86400    => ['день', 'дня', 'дней'],
            3600     => ['час', 'часа', 'часов'],
            60       => ['минуту', 'минуты', 'минут'],
        ];
        foreach ($units as $secs => $forms) {
            if ($diff >= $secs) {
                $n      = intdiv($diff, $secs);
                $mod100 = $n % 100;
                $mod10  = $n % 10;
                if ($mod10 === 1 && $mod100 !== 11) {
                    $form = $forms[0];
                } elseif ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14)) {
                    $form = $forms[1];
                } else {
                    $form = $forms[2];
                }

                return $n . ' ' . $form . ' назад';
            }
        }

        return 'только что';
    }

    // ---------- Мои лоты ----------

    public function myListings()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('market/my_listings', [
            'character'   => $character,
            'categories'  => self::CATEGORIES,
            'rarityNames' => self::RARITY_NAMES,
            'filters'     => $this->readFilters(),
            'maxListings' => self::MAX_ACTIVE_LISTINGS,
        ]);
    }

    /** JSON своих лотов: GET /market/myListingsData. */
    public function myListingsData()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $cid     = (int) $character->id;
        $filter  = $this->readFilters();
        $db      = db_connect();

        $countQuery = $db->table('market_listings')
            ->join('items', 'items.id = market_listings.item_id')
            ->where('market_listings.status', 'active')
            ->where('market_listings.seller_id', $cid);
        self::applyFiltersStatic($countQuery, $filter);
        $total = (int) $countQuery->countAllResults();

        $totalPages = max(1, (int) ceil($total / self::PER_PAGE));
        $page       = (int) ($this->request->getGet('page') ?: 1);
        $page       = $page > 0 ? min($page, 10000) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * self::PER_PAGE;

        $builder = $db->table('market_listings')
            ->select('market_listings.*, items.name, items.type, items.stat, items.value, items.price AS npc_price,
                      items.emoji, items.rarity, items.required_level,
                      characters.name AS seller_name, characters.tag AS seller_tag')
            ->join('items', 'items.id = market_listings.item_id')
            ->join('characters', 'characters.id = market_listings.seller_id', 'left')
            ->where('market_listings.status', 'active')
            ->where('market_listings.seller_id', $cid);
        self::applyFiltersStatic($builder, $filter);
        $rows = $builder->orderBy('market_listings.id', 'DESC')->get(self::PER_PAGE, $offset)->getResult();

        $listings = [];
        foreach ($rows as $r) {
            $listings[] = $this->listingPayload($r, $cid);
        }

        $activeCount = (int) $db->table('market_listings')
            ->where('seller_id', $cid)->where('status', 'active')->countAllResults();

        return $this->response->setJSON([
            'success'      => true,
            'listings'     => $listings,
            'page'         => $page,
            'per_page'     => self::PER_PAGE,
            'total_items'  => $total,
            'total_pages'  => $totalPages,
            'from'         => $total > 0 ? $offset + 1 : 0,
            'to'           => min($offset + self::PER_PAGE, $total),
            'active_count' => $activeCount,
            'max_listings' => self::MAX_ACTIVE_LISTINGS,
        ]);
    }

    // ---------- История сделок ----------

    public function history()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        return view('market/history', ['character' => $character]);
    }

    /** JSON истории: GET /market/historyData?page=N. */
    public function historyData()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $cid = (int) $character->id;
        $db  = db_connect();

        $total = (int) $db->table('market_history')
            ->groupStart()->where('seller_id', $cid)->orWhere('buyer_id', $cid)->groupEnd()
            ->countAllResults();

        $perPage    = 25;
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page       = (int) ($this->request->getGet('page') ?: 1);
        $page       = $page > 0 ? min($page, 10000) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $rows = $db->table('market_history')
            ->select('market_history.*, items.name, items.type, items.emoji, items.rarity,
                      seller.name AS seller_name, seller.tag AS seller_tag,
                      buyer.name AS buyer_name, buyer.tag AS buyer_tag')
            ->join('items', 'items.id = market_history.item_id')
            ->join('characters seller', 'seller.id = market_history.seller_id', 'left')
            ->join('characters buyer', 'buyer.id = market_history.buyer_id', 'left')
            ->groupStart()->where('market_history.seller_id', $cid)->orWhere('market_history.buyer_id', $cid)->groupEnd()
            ->orderBy('market_history.sold_at', 'DESC')
            ->orderBy('market_history.id', 'DESC')
            ->get($perPage, $offset)->getResult();

        $deals = [];
        foreach ($rows as $r) {
            $isPurchase  = (int) $r->buyer_id === $cid;
            $counterpart = $isPurchase
                ? ['name' => (string) ($r->seller_name ?? 'Неизвестный'), 'tag' => (string) ($r->seller_tag ?? '0000')]
                : ['name' => (string) ($r->buyer_name ?? 'Неизвестный'), 'tag' => (string) ($r->buyer_tag ?? '0000')];
            $icon = (string) game_icon_src((string) $r->emoji, (string) $r->type);
            if ($icon === '' && in_array((string) $r->type, ['material', 'ore'], true)) {
                $icon = '/img/ores/copper_ore.png';
            }
            $deals[] = [
                'id'           => (int) $r->id,
                'direction'    => $isPurchase ? 'buy' : 'sell',
                'item_id'      => (int) $r->item_id,
                'name'         => (string) $r->name,
                'type'         => (string) $r->type,
                'rarity'       => (string) ($r->rarity ?: 'common'),
                'rarity_class' => self::RARITY_CLASS[$r->rarity] ?? 'rarity-common',
                'icon'         => $icon,
                'emoji'        => (string) $r->emoji,
                'quantity'     => (int) $r->quantity,
                'unit_price'   => (int) $r->unit_price,
                'total_price'  => (int) $r->total_price,
                'counterparty' => $counterpart,
                'sold_at'      => (string) $r->sold_at,
                'sold_ago'     => $this->ago($r->sold_at),
            ];
        }

        return $this->response->setJSON([
            'success'     => true,
            'deals'       => $deals,
            'page'        => $page,
            'total_items' => $total,
            'total_pages' => $totalPages,
            'from'        => $total > 0 ? $offset + 1 : 0,
            'to'          => min($offset + $perPage, $total),
        ]);
    }

    // ---------- Выставление лота ----------

    /**
     * POST /market/list — выставить предмет из сумки на рынок (эскроу).
     * Тело: inv_id, price (за 1 шт.), quantity, payout_to_bank.
     *
     *  - расходники/материалы — один лот с указанным `quantity`;
     *  - экипировка/инструменты — `quantity` отдельных лотов по 1 экземпляру
     *    (каждый со своим `item_level`/`rolled_value`), в пределах лимита
     *    `MAX_ACTIVE_LISTINGS`.
     */
    public function list()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->json(['success' => false, 'message' => 'Не авторизован'], 401);
        }

        $invId    = (int) $this->request->getPost('inv_id');
        $quantity = (int) $this->request->getPost('quantity');
        $price    = $this->parseAmount($this->request->getPost('price'));
        // Куда зачислить выручку при продаже: 0 — кошелёк (без комиссии),
        // 1 — основной банковский счёт с удержанием 2.5%.
        $payoutToBank = (int) $this->request->getPost('payout_to_bank') === 1 ? 1 : 0;

        if ($invId <= 0) {
            return $this->json(['success' => false, 'message' => 'Некорректный предмет']);
        }
        if ($price < 1 || $price > self::MAX_PRICE) {
            return $this->json(['success' => false, 'message' => 'Укажите цену от 1 до ' . $this->formatAmount(self::MAX_PRICE)]);
        }
        if ($quantity < 1) {
            return $this->json(['success' => false, 'message' => 'Укажите количество не меньше 1']);
        }
        // За один раз выставляется не более 20 предметов.
        $requested = min($quantity, self::MAX_LIST_PER_REQUEST);

        $db = db_connect();
        $db->transBegin();

        try {
            $locked = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
            if (! $locked) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Персонаж не найден'], 404);
            }

            $active = (int) $db->table('market_listings')
                ->where('seller_id', (int) $locked->id)
                ->where('status', 'active')
                ->countAllResults();
            if ($active >= self::MAX_ACTIVE_LISTINGS) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Достигнут лимит ' . self::MAX_ACTIVE_LISTINGS . ' активных лотов']);
            }

            $row = $db->query('SELECT * FROM inventory WHERE id = ? FOR UPDATE', [$invId])->getRow();
            if (! $row || (int) $row->character_id !== (int) $locked->id) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Предмет не найден в инвентаре']);
            }
            if ((int) $row->equipped === 1) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Снимите предмет перед выставлением на рынок']);
            }
            if ((int) ($row->is_locked ?? 0) === 1) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Предмет заблокирован — снимите блокировку в инвентаре']);
            }

            $item = (new ItemModel())->find((int) $row->item_id);
            if (! $item) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Предмет не найден в каталоге']);
            }

            // Экипировка и инструменты — каждый лот = отдельный экземпляр (свой
            // item_level/rolled_value), поэтому из стопки создаётся N лотов по 1 шт.
            $isInstance = ItemLevels::isInstanceType((string) $item->type);
            $available  = (int) $row->quantity;
            $qty        = min($requested, $available);

            if ($qty < 1) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Недостаточно предметов в сумке']);
            }

            // Лимит активных лотов: экипировка займёт `qty` строк, стаки — одну.
            $slotsNeeded = $isInstance ? $qty : 1;
            if ($active + $slotsNeeded > self::MAX_ACTIVE_LISTINGS) {
                $free = max(0, self::MAX_ACTIVE_LISTINGS - $active);
                $db->transRollback();
                return $this->json([
                    'success' => false,
                    'message' => $free > 0
                        ? 'Можно выставить не больше ' . $free . ' шт.: лимит ' . self::MAX_ACTIVE_LISTINGS . ' активных лотов'
                        : 'Достигнут лимит ' . self::MAX_ACTIVE_LISTINGS . ' активных лотов',
                ]);
            }

            // Эскроу: списываем предметы из сумки.
            if ($qty >= $available) {
                $db->table('inventory')->where('id', $row->id)->delete();
            } else {
                $db->table('inventory')->where('id', $row->id)->update([
                    'quantity'   => $available - $qty,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }

            $now = date('Y-m-d H:i:s');
            if ($isInstance) {
                // N отдельных лотов по 1 экземпляру с одинаковой ценой и настройкой выплаты.
                $lots = [];
                for ($i = 0; $i < $qty; $i++) {
                    $lots[] = [
                        'seller_id'      => (int) $locked->id,
                        'item_id'        => (int) $row->item_id,
                        'quantity'       => 1,
                        'price'          => $price,
                        'item_level'     => (int) ($row->item_level ?? 0),
                        'rolled_value'   => (int) ($row->rolled_value ?? 0),
                        'payout_to_bank' => $payoutToBank,
                        'status'         => 'active',
                        'created_at'     => $now,
                    ];
                }
                $db->table('market_listings')->insertBatch($lots);
            } else {
                $db->table('market_listings')->insert([
                    'seller_id'      => (int) $locked->id,
                    'item_id'        => (int) $row->item_id,
                    'quantity'       => $qty,
                    'price'          => $price,
                    'item_level'     => (int) ($row->item_level ?? 0),
                    'rolled_value'   => (int) ($row->rolled_value ?? 0),
                    'payout_to_bank' => $payoutToBank,
                    'status'         => 'active',
                    'created_at'     => $now,
                ]);
            }

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Не удалось выставить лот'], 500);
            }
            $db->transCommit();

            $fresh = (new CharacterModel())->find($locked->id);
            return $this->json([
                'success'      => true,
                'message'      => 'Выставлено на рынок: ' . $item->name . ' ×' . $qty . ' по ' . $this->formatAmount($price) . ' золота',
                'quantity'     => $qty,
                'lots_created' => $slotsNeeded,
                'active_count' => $active + $slotsNeeded,
                'state'        => $this->characterState($fresh),
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Market list failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['success' => false, 'message' => 'Не удалось выставить лот'], 500);
        }
    }

    // ---------- Покупка лота ----------

    /**
     * POST /market/buy — купить активный лот.
     * Тело: listing_id, pay_from = wallet|bank, quantity (для стаков).
     *
     * Оплата кошельком — 0% комиссии; оплата с банковского счёта — +2.5%
     * (сбор за банковскую операцию). Продавец получает чистую сумму лота
     * на банковский счёт (+0%) с записью в bank_transactions и уведомлением
     * в ленте событий — золото не сгорает, если он офлайн.
     */
    public function buy()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->json(['success' => false, 'message' => 'Не авторизован'], 401);
        }

        $listingId = (int) $this->request->getPost('listing_id');
        $payFrom   = (string) $this->request->getPost('pay_from');
        $reqQty    = (int) $this->request->getPost('quantity');
        if ($listingId <= 0) {
            return $this->json(['success' => false, 'message' => 'Некорректный лот']);
        }
        if (! in_array($payFrom, ['wallet', 'bank'], true)) {
            $payFrom = 'wallet';
        }

        $db = db_connect();
        $db->transBegin();

        try {
            // 1. Блокируем лот — это «замок» на покупку. Первый запрос побеждает,
            //    остальные параллельные попадут на status != 'active'.
            $listing = $db->query('SELECT * FROM market_listings WHERE id = ? FOR UPDATE', [$listingId])->getRow();
            if (! $listing) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Лот не найден']);
            }
            if ((string) $listing->status !== 'active') {
                $db->transRollback();
                return $this->json(['success' => false, 'sold' => true, 'message' => 'Лот уже продан или снят с продажи']);
            }
            if ((int) $listing->seller_id === (int) $character->id) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Нельзя покупать свой лот']);
            }

            $item = (new ItemModel())->find((int) $listing->item_id);
            if (! $item) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Предмет не найден в каталоге'], 500);
            }

            $isInstance = ItemLevels::isInstanceType((string) $item->type);
            $maxQty     = (int) $listing->quantity;
            $qty        = $isInstance ? $maxQty : max(1, min($reqQty > 0 ? $reqQty : $maxQty, $maxQty));

            $unitPrice = (int) $listing->price;
            $baseCost  = $unitPrice * $qty;

            // Комиссия за оплату с банка +2.5% (округление вверх).
            $totalCost = $payFrom === 'bank' ? (int) ceil($baseCost * (1 + self::BANK_FEE_RATE)) : $baseCost;
            $fee       = $totalCost - $baseCost;

            return $this->completePurchase($db, $character, $listing, $item, $qty, $unitPrice, $baseCost, $totalCost, $fee, $payFrom);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Market buy failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['success' => false, 'message' => 'Покупка не завершена'], 500);
        }
    }

    /** Денежная и предметная часть покупки — внутри открытой транзакции. */
    private function completePurchase($db, $character, $listing, $item, int $qty, int $unitPrice, int $baseCost, int $totalCost, int $fee, string $payFrom)
    {
        // Блокируем строки персонажей в ДЕТЕРМИНИРОВАННОМ порядке (id ASC),
        // чтобы покупатель и продавец не могли взаимно заблокироваться.
        $ids = [(int) $character->id, (int) $listing->seller_id];
        sort($ids);
        $rows = [];
        foreach ($ids as $id) {
            $row = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [$id])->getRow();
            if (! $row) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Персонаж не найден'], 404);
            }
            $rows[$id] = $row;
        }
        $buyer  = $rows[(int) $character->id];
        $seller = $rows[(int) $listing->seller_id];

        // Проверяем достаточность средств под блокировкой.
        $wallet = (int) $buyer->gold;
        $bankB  = (int) ($buyer->bank_balance ?? 0);
        if ($payFrom === 'bank') {
            if ($bankB < $totalCost) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Недостаточно золота на банковском счёте (с учётом комиссии 2.5%)']);
            }
        } elseif ($wallet < $totalCost) {
            $db->transRollback();
            return $this->json(['success' => false, 'message' => 'Недостаточно золота в кошельке']);
        }

        $now = date('Y-m-d H:i:s');

        // Списание у покупателя.
        if ($payFrom === 'bank') {
            $db->table('characters')->where('id', $buyer->id)->update(['bank_balance' => $bankB - $totalCost]);
            $this->insertBankTx($db, (int) $buyer->id, 'withdraw', $totalCost, $now);
        } else {
            $db->table('characters')->where('id', $buyer->id)->update(['gold' => $wallet - $totalCost]);
        }

        // Начисление продавцу — по настройке лота:
        //  - кошелёк (`characters.gold`), без комиссии;
        //  - основной банковский счёт (`characters.bank_balance`) с удержанием
        //    комиссии 2.5% и записью операции в `bank_transactions`.
        $payoutToBank = (int) ($listing->payout_to_bank ?? 0) === 1;
        $sellerFee    = 0;
        if ($payoutToBank) {
            $sellerFee = (int) ceil($baseCost * self::BANK_FEE_RATE);
        }
        $sellerNet = max(0, $baseCost - $sellerFee);

        if ($payoutToBank) {
            $db->table('characters')->where('id', $seller->id)->update([
                'bank_balance' => (int) ($seller->bank_balance ?? 0) + $sellerNet,
            ]);
            $this->insertBankTx($db, (int) $seller->id, 'deposit', $sellerNet, $now);
        } else {
            $db->table('characters')->where('id', $seller->id)->update([
                'gold' => (int) ($seller->gold ?? 0) + $sellerNet,
            ]);
        }

        // Закрываем лот (или уменьшаем остаток для стаков).
        $maxQty = (int) $listing->quantity;
        if ($qty >= $maxQty) {
            $db->table('market_listings')->where('id', $listing->id)->update([
                'status'   => 'sold',
                'sold_at'  => $now,
                'buyer_id' => (int) $buyer->id,
            ]);
        } else {
            $db->table('market_listings')->where('id', $listing->id)->update(['quantity' => $maxQty - $qty]);
        }

        // Выдаём предмет покупателю — экземпляр 1:1 по уровню и стату.
        $this->grantMarketItem($db, (int) $buyer->id, $item, (int) $listing->item_level, (int) $listing->rolled_value, $qty);

        // Сделка в журнал.
        $db->table('market_history')->insert([
            'listing_id'  => (int) $listing->id,
            'item_id'     => (int) $listing->item_id,
            'seller_id'   => (int) $seller->id,
            'buyer_id'    => (int) $buyer->id,
            'quantity'    => $qty,
            'unit_price'  => $unitPrice,
            'total_price' => $baseCost,
            'fee_paid'    => $fee,
            'sold_at'     => $now,
        ]);

        if ($db->transStatus() === false) {
            $db->transRollback();
            return $this->json(['success' => false, 'message' => 'Покупка не завершена'], 500);
        }
        $db->transCommit();

        // Уведомление продавцу (лента событий) — после коммита.
        $sellerNet = max(0, $baseCost - ($payoutToBank ? (int) ceil($baseCost * self::BANK_FEE_RATE) : 0));
        $sellerNote = $payoutToBank ? ' на банковский счёт' : ' в кошелёк';
        $this->logEvent((int) $seller->id, 'market', "Продан лот: {$item->name} ×{$qty} за " . $this->formatAmount($sellerNet) . ' золота' . $sellerNote, 'common', '/img/misc/coin.png');

        $fresh   = (new CharacterModel())->find($buyer->id);
        $message = 'Куплено: ' . $item->name . ' ×' . $qty . ' за ' . $this->formatAmount($totalCost) . ' золота';
        if ($fee > 0) {
            $message .= ' (включая комиссию ' . $this->formatAmount($fee) . ')';
        }

        return $this->json([
            'success'   => true,
            'message'   => $message,
            'fee'       => $fee,
            'total'     => $totalCost,
            'remaining' => max(0, $maxQty - $qty),
            'state'     => $this->characterState($fresh),
        ]);
    }

    /** Запись банковской операции с уникальным SHA-256 хэшем (аддитивно, внутри транзакции). */
    private function insertBankTx($db, int $characterId, string $type, int $amount, string $now): void
    {
        $db->table('bank_transactions')->insert([
            'character_id'     => $characterId,
            'type'             => $type,
            'amount'           => $amount,
            'transaction_hash' => hash('sha256', $characterId . '|' . $type . '|' . $amount . '|' . microtime(true) . '|' . bin2hex(random_bytes(16))),
            'created_at'       => $now,
        ]);
    }

    /**
     * Выдача предмета покупателю с сохранением экземпляра (уровень + стат).
     * Стакаемые материалы склеиваются по item_id; экипировка/инструменты —
     * только при полном совпадении item_id + item_level + rolled_value.
     */
    private function grantMarketItem($db, int $characterId, object $item, int $itemLevel, int $rolledValue, int $qty): void
    {
        $type = (string) $item->type;
        (new \App\Libraries\CollectionService())->unlockInTx($db, $characterId, \App\Libraries\CollectionService::TYPE_ITEM, (int) $item->id);
        $builder = $db->table('inventory')
            ->where('character_id', $characterId)
            ->where('item_id', (int) $item->id)
            ->where('equipped', 0)
            ->where('is_locked', 0);

        if (ItemLevels::isInstanceType($type)) {
            $builder->where('item_level', $itemLevel)->where('rolled_value', $rolledValue);
        }

        $existing = $builder->orderBy('id', 'ASC')->get()->getRow();
        if ($existing) {
            $db->table('inventory')->where('id', $existing->id)
                ->set('quantity', 'quantity + ' . $qty, false)->update();
        } else {
            $db->table('inventory')->insert([
                'character_id' => $characterId,
                'item_id'      => (int) $item->id,
                'quantity'     => $qty,
                'equipped'     => 0,
                'is_locked'    => 0,
                'item_level'   => $itemLevel,
                'rolled_value' => $rolledValue,
                'created_at'   => date('Y-m-d H:i:s'),
                'updated_at'   => date('Y-m-d H:i:s'),
            ]);
        }
    }

    // ---------- Снятие лотов ----------

    /** POST /market/cancel — снять один свой лот и вернуть предмет в сумку. */
    public function cancel()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->json(['success' => false, 'message' => 'Не авторизован'], 401);
        }

        $ids = [(int) $this->request->getPost('listing_id')];
        if ($ids[0] <= 0) {
            return $this->json(['success' => false, 'message' => 'Некорректный лот']);
        }

        return $this->cancelListings($character, $ids);
    }

    /** POST /market/cancel-bulk — массовое снятие своих лотов (ids через запятую). */
    public function cancelBulk()
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->json(['success' => false, 'message' => 'Не авторизован'], 401);
        }

        $raw = (string) $this->request->getPost('ids');
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), static fn ($v) => $v > 0)));
        $ids = array_slice($ids, 0, self::MAX_ACTIVE_LISTINGS);
        if ($ids === []) {
            return $this->json(['success' => false, 'message' => 'Ничего не выбрано']);
        }

        return $this->cancelListings($character, $ids);
    }

    /** Общая логика отмены: FOR UPDATE лотов, проверка владельца, возврат в сумку. */
    private function cancelListings($character, array $ids)
    {
        $db = db_connect();
        $db->transBegin();

        try {
            $lockedSeller = $db->query('SELECT * FROM characters WHERE id = ? FOR UPDATE', [(int) $character->id])->getRow();
            if (! $lockedSeller) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Персонаж не найден'], 404);
            }

            $cancelled = 0;
            $now       = date('Y-m-d H:i:s');

            foreach ($ids as $id) {
                $listing = $db->query('SELECT * FROM market_listings WHERE id = ? FOR UPDATE', [$id])->getRow();
                if (! $listing) {
                    continue;
                }
                // Только свои лоты и только активные (IDOR-защита).
                if ((int) $listing->seller_id !== (int) $lockedSeller->id || (string) $listing->status !== 'active') {
                    continue;
                }

                $item = (new ItemModel())->find((int) $listing->item_id);
                if (! $item) {
                    continue;
                }

                $this->grantMarketItem($db, (int) $lockedSeller->id, $item, (int) $listing->item_level, (int) $listing->rolled_value, (int) $listing->quantity);

                $db->table('market_listings')->where('id', $listing->id)->update(['status' => 'cancelled']);
                $cancelled++;
            }

            if ($db->transStatus() === false) {
                $db->transRollback();
                return $this->json(['success' => false, 'message' => 'Не удалось снять лоты'], 500);
            }
            $db->transCommit();

            if ($cancelled === 0) {
                return $this->json(['success' => false, 'message' => 'Активные лоты для снятия не найдены']);
            }

            $fresh = (new CharacterModel())->find($lockedSeller->id);
            return $this->json([
                'success'   => true,
                'cancelled' => $cancelled,
                'message'   => $cancelled === 1 ? 'Лот снят, предмет возвращён в сумку' : 'Снято лотов: ' . $cancelled,
                'state'     => $this->characterState($fresh),
            ]);
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Market cancel failed: {message}', ['message' => $e->getMessage()]);
            return $this->json(['success' => false, 'message' => 'Не удалось снять лоты'], 500);
        }
    }

    // ---------- Инспекция предмета ----------

    /** GET /item/inspect/{id} — страница предмета: метрики, рынок, график средних цен. */
    public function inspect(int $itemId = 0)
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return redirect()->to('/login');
        }

        $item = (new ItemModel())->find($itemId);
        if (! $item) {
            return redirect()->to('/market/listings');
        }

        $db   = db_connect();
        $data = $this->itemStatsData($db, (int) $character->id, (int) $item->id);

        $chartRows = $db->query(
            'SELECT DATE(sold_at) AS day, AVG(unit_price) AS avg_price, COUNT(*) AS cnt
             FROM market_history WHERE item_id = ? AND sold_at >= ?
             GROUP BY DATE(sold_at) ORDER BY day ASC LIMIT 180',
            [(int) $item->id, date('Y-m-d', strtotime('-90 days'))]
        )->getResult();
        $chart = [];
        foreach ($chartRows as $row) {
            $chart[] = ['date' => (string) $row->day, 'avg' => (int) round((float) $row->avg_price), 'count' => (int) $row->cnt];
        }

        $payload = [
            'item' => [
                'id'          => (int) $item->id,
                'name'        => (string) $item->name,
                'type'        => (string) $item->type,
                'type_name'   => ItemModel::TYPE_NAMES[$item->type] ?? (string) $item->type,
                'rarity'      => (string) ($item->rarity ?: 'common'),
                'rarity_name' => self::RARITY_NAMES[$item->rarity] ?? (string) $item->rarity,
                'rarity_class' => self::RARITY_CLASS[$item->rarity] ?? 'rarity-common',
                'description' => (string) ($item->description ?? ''),
                'npc_price'   => (int) ($item->price ?? 0),
                'value'       => (int) ($item->value ?? 0),
                'stat'        => (string) ($item->stat ?? ''),
                'level'       => (int) ($item->required_level ?? 0),
                'created_at'  => (string) ($item->created_at ?? ''),
                'icon'        => $this->itemIcon($item),
            ],
            'chart' => $chart,
        ];

        return view('item/inspect', ['character' => $character] + $data + $payload);
    }

    /** JSON метрик/рынка для модалки инвентаря: GET /item/stats/{id}. */
    public function stats(int $itemId = 0)
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $item = (new ItemModel())->find($itemId);
        if (! $item) {
            return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден']);
        }

        return $this->response->setJSON(['success' => true] + $this->itemStatsData(db_connect(), (int) $character->id, $itemId));
    }

    /**
     * Статистика цен за 30 дней для модалки «Выставить на рынок»:
     * средняя/минимальная/максимальная цена сделок и число сделок.
     * GET /item/stats/{id}?days=30
     */
    public function priceStats(int $itemId = 0)
    {
        $character = $this->currentCharacter();
        if (! $character) {
            return $this->response->setStatusCode(401)->setJSON(['success' => false, 'message' => 'Не авторизован']);
        }

        $item = (new ItemModel())->find($itemId);
        if (! $item) {
            return $this->response->setJSON(['success' => false, 'message' => 'Предмет не найден']);
        }

        $days = (int) ($this->request->getGet('days') ?: 30);
        $days = ($days >= 1 && $days <= 90) ? $days : 30;
        $from = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));

        $db  = db_connect();
        $row = $db->table('market_history')
            ->select('AVG(unit_price) AS avg_price, MIN(unit_price) AS min_price, MAX(unit_price) AS max_price, COUNT(*) AS deals')
            ->where('item_id', (int) $item->id)
            ->where('sold_at >=', $from)
            ->get()->getRow();

        $deals = $row ? (int) $row->deals : 0;

        return $this->response->setJSON([
            'success'     => true,
            'item_id'     => (int) $item->id,
            'days'        => $days,
            'has_data'    => $deals > 0,
            'deals'       => $deals,
            'avg_price'   => $deals > 0 ? (int) round((float) $row->avg_price) : 0,
            'min_price'   => $deals > 0 ? (int) $row->min_price : 0,
            'max_price'   => $deals > 0 ? (int) $row->max_price : 0,
        ]);
    }

    /**
     * Метрики предмета: «у вас», оборот в игре, продажи, диапазон цен лотов,
     * средняя цена сделок.
     *
     * @return array<string,int>
     */
    private function itemStatsData($db, int $characterId, int $itemId): array
    {
        $own = 0;
        foreach (['inventory', 'storage'] as $table) {
            $own += (int) ($db->table($table)->selectSum('quantity')
                ->where('character_id', $characterId)->where('item_id', $itemId)->get()->getRow()->quantity ?? 0);
        }

        $circulation = 0;
        foreach (['inventory', 'storage'] as $table) {
            $circulation += (int) ($db->table($table)->selectSum('quantity')->where('item_id', $itemId)->get()->getRow()->quantity ?? 0);
        }
        $circulation += (int) ($db->table('market_listings')->selectSum('quantity')
            ->where('item_id', $itemId)->where('status', 'active')->get()->getRow()->quantity ?? 0);

        $soldTotal = (int) ($db->table('market_history')->selectSum('quantity')->where('item_id', $itemId)->get()->getRow()->quantity ?? 0);

        $active = $db->table('market_listings')
            ->select('MIN(price) AS min_price, MAX(price) AS max_price, COUNT(*) AS cnt')
            ->where('item_id', $itemId)->where('status', 'active')->get()->getRow();

        $avgRow    = $db->table('market_history')->select('AVG(unit_price) AS avg_price, COUNT(*) AS deals')
            ->where('item_id', $itemId)->get()->getRow();
        $avgPrice  = ($avgRow && $avgRow->avg_price !== null) ? (int) round((float) $avgRow->avg_price) : 0;

        return [
            'own'          => $own,
            'in_collection' => (new \App\Libraries\CollectionService())->has($characterId, \App\Libraries\CollectionService::TYPE_ITEM, $itemId),
            'circulation'  => $circulation,
            'sold_total'   => $soldTotal,
            'deal_count'   => $avgRow ? (int) $avgRow->deals : 0,
            'avg_price'    => $avgPrice,
            'market_min'   => (int) ($active->min_price ?? 0),
            'market_max'   => (int) ($active->max_price ?? 0),
            'market_count' => (int) ($active->cnt ?? 0),
        ];
    }

    /** Иконка каталога с фолбэком для материалов. */
    private function itemIcon(object $item): string
    {
        $icon = (string) game_icon_src((string) ($item->emoji ?? ''), (string) $item->type);
        if ($icon === '' && in_array((string) $item->type, ['material', 'ore'], true)) {
            $icon = '/img/ores/copper_ore.png';
        }

        return $icon;
    }
}
