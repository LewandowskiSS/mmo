<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<?php
$rarityColorMap = [
    'common'    => 'rarity-common',
    'uncommon'  => 'rarity-uncommon',
    'rare'      => 'rarity-rare',
    'elite'     => 'rarity-elite',
    'epic'      => 'rarity-epic',
    'legendary' => 'rarity-legendary',
    'celestial' => 'rarity-celestial',
    'exotic'    => 'rarity-exotic',
    'mythic'    => 'rarity-mythic',
    'ancient'   => 'rarity-ancient-textured',
];
$typeNames = \App\Models\ItemModel::TYPE_NAMES;
$rarityNames = [
    'common'    => 'Обычный',
    'uncommon'  => 'Необычный',
    'rare'      => 'Редкий',
    'elite'     => 'Элитный',
    'epic'      => 'Эпический',
    'legendary' => 'Легендарный',
    'celestial' => 'Небесный',
    'exotic'    => 'Экзотический',
    'mythic'    => 'Мифический',
    'ancient'   => 'Древний',
];
$rarityHex = [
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
$filterQuery = [
    'item_name' => $filterName,
    'rarities' => $filterRarities,
    'types' => $filterTypes,
];
if (($filterLevelMin ?? 0) > 0) { $filterQuery['level_min'] = (int) $filterLevelMin; }
if (($filterLevelMax ?? 0) > 0) { $filterQuery['level_max'] = (int) $filterLevelMax; }
if (! empty($filterLevelAvailable)) { $filterQuery['level_available'] = 1; }
$charLevel = (int) ($character->level ?? 1);
$sortLink = function (string $key, string $label) use ($order_col, $order, $filterQuery): string {
    $arrow = '';
    if ($order_col === $key) {
        $arrow = $order === 'asc' ? ' <svg class="inline w-3 h-3 align-middle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"></polyline></svg>' : ' <svg class="inline w-3 h-3 align-middle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>';
    }
    $nextOrder = ($order_col === $key && $order === 'asc') ? 'desc' : 'asc';
    $cls = $order_col === $key ? 'text-sky-400 hover:text-sky-300' : 'text-sky-400 hover:text-sky-300';
    $query = http_build_query(array_merge($filterQuery, ['page' => 1, 'order_col' => $key, 'order' => $nextOrder]));
    return '<a href="?' . esc($query) . '" class="' . $cls . '">' . $label . $arrow . '</a>';
};
$pageLink = function (int $p) use ($order_col, $order, $filterQuery): string {
    $params = array_merge($filterQuery, ['page' => $p]);
    if ($order_col !== '') {
        $params['order_col'] = $order_col;
        $params['order'] = $order;
    }
    return '?' . http_build_query($params);
};
$sellableIds = [];
foreach ($items as $i) {
    // `$items` — массив уже сериализованных записей (inventoryItemPayload).
    $row = is_array($i) ? $i : (array) $i;
    if (empty($row['equipped'])) {
        $sellableIds[] = (int) $row['inv_id'];
    }
}
$icon = function ($e, $type = ''): string {
    $e   = (string) $e;
    $src = game_icon_src($e, (string) $type);
    if ($src !== '') {
        return '<img src="' . esc($src) . '" class="w-6 h-6 object-contain" alt="">';
    }
    return '<span class="text-xl">' . esc($e) . '</span>';
};
?>
<script>
window.__INV_SEED__ = <?= json_encode([
    'items'       => $items,
    'page'        => (int) $page,
    'totalPages'  => (int) $totalPages,
    'total'       => (int) $total,
    'perPage'     => (int) ($perPage ?? 25),
    'from'        => (int) ($from ?? 0),
    'to'          => (int) ($to ?? 0),
    'used'        => (int) $used,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>

<div class="space-y-6" x-data="inventoryPage(<?= htmlspecialchars(json_encode($sellableIds), ENT_QUOTES) ?>, window.__INV_SEED__)">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold flex items-center gap-2 whitespace-nowrap"><img src="/img/misc/bag.png" class="inline-block w-8 h-8 align-middle object-contain shrink-0" alt="инвентарь"> Инвентарь</h1>
        <a href="/" class="text-sm text-slate-400 hover:text-white flex items-center gap-1"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg> Назад</a>
    </div>

    <!-- Активные фильтры (чипсы) -->
    <?php if ($filterName !== '' || $filterRarities !== [] || $filterTypes !== []): ?>
        <?php
        $chipLink = function (array $patch) use ($filterQuery): string {
            $params = $filterQuery;
            foreach ($patch as $key => $value) {
                if ($value === [] || $value === '') {
                    unset($params[$key]);
                } else {
                    $params[$key] = $value;
                }
            }
            return '?' . http_build_query($params);
        };
        ?>
        <div class="flex flex-wrap items-center gap-2">
            <?php if ($filterName !== ''): ?>
                <a href="<?= esc($chipLink(['item_name' => ''])) ?>"
                    class="inline-flex items-center gap-1 rounded-full border border-indigo-500/40 bg-indigo-500/15 px-3 py-1 text-xs text-indigo-200 hover:bg-indigo-500/25">
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    Имя: <?= esc($filterName) ?> <span aria-hidden="true">×</span>
                </a>
            <?php endif; ?>
            <?php foreach ($filterRarities as $r): ?>
                <a href="<?= esc($chipLink(['rarities' => array_values(array_diff($filterRarities, [$r]))])) ?>"
                    class="inline-flex items-center gap-1 rounded-full border border-amber-500/40 bg-amber-500/15 px-3 py-1 text-xs text-amber-200 hover:bg-amber-500/25">
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.9 6.6 7.1.6-5.4 4.7 1.6 7-6.2-3.7-6.2 3.7 1.6-7-5.4-4.7 7.1-.6L12 2z"></path></svg>
                    <?= esc($rarityNames[$r] ?? $r) ?> <span aria-hidden="true">×</span>
                </a>
            <?php endforeach; ?>
            <?php foreach ($filterTypes as $t): ?>
                <a href="<?= esc($chipLink(['types' => array_values(array_diff($filterTypes, [$t]))])) ?>"
                    class="inline-flex items-center gap-1 rounded-full border border-sky-500/40 bg-sky-500/15 px-3 py-1 text-xs text-sky-200 hover:bg-sky-500/25">
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                    <?= esc($typeNames[$t] ?? $t) ?> <span aria-hidden="true">×</span>
                </a>
            <?php endforeach; ?>
            <a href="<?= esc($chipLink(['item_name' => '', 'rarities' => [], 'types' => []])) ?>"
                class="inline-flex items-center gap-1 rounded-full border border-slate-600 bg-slate-800 px-3 py-1 text-xs text-slate-300 hover:bg-slate-700">
                Сбросить всё
            </a>
        </div>
    <?php endif; ?>

    <div class="flex gap-2 text-sm">
        <button type="button" @click="view = 'bag'"
            :class="view === 'bag' ? 'bg-slate-600 text-white font-semibold' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'"
            class="px-4 py-2 rounded-lg transition-colors\"><img src="/img/misc/bag.png" class="inline-block w-5 h-5 align-middle object-contain" alt="инвентарь"> Инвентарь</button>
        <button type="button" @click="view = 'equipped'"
            :class="view === 'equipped' ? 'bg-slate-600 text-white font-semibold' : 'bg-slate-800 text-slate-300 hover:bg-slate-700'"
            class="px-4 py-2 rounded-lg transition-colors"><img src="/img/equipment/Helm.png" class="inline-block w-5 h-5 align-middle object-contain" alt="экипировано"> Экипировано</button>
        <a href="/game/storage" class="px-4 py-2 rounded-lg transition-colors <?= (uri_string() == 'game/storage') ? 'bg-slate-600 text-white font-semibold' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' ?>"><?= game_icon('/img/misc/storage.png', 'inline-block w-5 h-5 align-middle object-contain mr-1') ?> Хранилище</a>
        <a href="#" class="px-4 py-2 rounded-lg bg-slate-800 text-slate-400 hover:bg-slate-700 inline-flex items-center gap-1.5"><svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg> Витрина (WIP)</a>
    </div>

    <?php if (empty($items) && empty($equippedItems) && $filterName === '' && $filterRarities === [] && $filterTypes === []): ?>
        <div class="text-center py-10 text-slate-500">
            <p class="mb-2"><img src="/img/misc/bag.png" class="w-14 h-14 mx-auto object-contain opacity-70" alt="пусто"></p>
            <p>Инвентарь пуст. Гуляй — предметы выпадают случайно!</p>
        </div>
    <?php else: ?>

    <!-- Подвкладка «Инвентарь» (сумка) -->
    <div x-show="view === 'bag'" class="space-y-6">

        <form method="get" action="/game/inventory" class="rounded-xl border border-slate-700 bg-slate-950/70 p-4 text-sm" x-data="{ rarityOpen: false, typeOpen: false }">
            <div class="mb-1 px-1 text-xs text-slate-400">Фильтр</div>
            <div class="grid grid-cols-2 gap-3 rounded-lg border border-slate-800 bg-black/20 p-3 sm:grid-cols-2 lg:grid-cols-5">
                <label class="col-span-2 space-y-1 text-xs text-slate-300 lg:col-span-1">
                    <span>Имя предмета</span>
                    <input name="item_name" value="<?= esc($filterName) ?>" type="search" placeholder="Например: Меч"
                        class="w-full rounded-md border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-500 focus:outline-none">
                </label>

                <div class="col-span-2 space-y-1 text-xs text-slate-300 lg:col-span-1">
                    <span>Уровень (От – До)</span>
                    <div class="flex items-center gap-2">
                        <input name="level_min" value="<?= ((int) ($filterLevelMin ?? 0)) > 0 ? (int) $filterLevelMin : '' ?>" type="number" min="0" max="700" placeholder="От"
                            class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-500 focus:outline-none">
                        <input name="level_max" value="<?= ((int) ($filterLevelMax ?? 0)) > 0 ? (int) $filterLevelMax : '' ?>" type="number" min="0" max="700" placeholder="До"
                            class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-indigo-500 focus:outline-none">
                    </div>
                    <label class="mt-1 flex cursor-pointer items-center gap-2 text-xs text-slate-300">
                        <input type="checkbox" name="level_available" value="1" class="accent-emerald-500" <?= ! empty($filterLevelAvailable) ? 'checked' : '' ?>>
                        Доступные по уровню (≤ <?= $charLevel ?>)
                    </label>
                </div>
                <div class="relative flex flex-col items-start space-y-1 text-xs text-slate-300 lg:col-start-4 lg:items-end">
                    <div>Редкость<?= $filterRarities !== [] ? ' (' . count($filterRarities) . ')' : '' ?></div>
                    <button type="button" @click="rarityOpen = !rarityOpen; typeOpen = false"
                        class="rounded-md bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-700">Добавить</button>
                    <div x-cloak x-show="rarityOpen" x-transition class="no-scrollbar absolute left-0 top-full z-30 mt-2 max-h-64 w-56 overflow-y-auto rounded-lg border border-slate-600 bg-slate-900 p-2 shadow-xl">
                        <?php foreach ($rarityNames as $key => $name): ?>
                            <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm text-slate-200 hover:bg-slate-800">
                                <input type="checkbox" name="rarities[]" value="<?= esc($key) ?>" class="accent-indigo-500" <?= in_array($key, $filterRarities, true) ? 'checked' : '' ?>>
                                <span class="<?= esc($rarityColorMap[$key] ?? 'text-slate-300') ?>"><?= esc($name) ?></span><span class="ml-auto text-xs text-slate-500"><?= esc($counts[$key] ?? 0) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="relative flex flex-col items-start space-y-1 text-xs text-slate-300 lg:col-start-5 lg:items-end">
                    <div>Тип предмета<?= $filterTypes !== [] ? ' (' . count($filterTypes) . ')' : '' ?></div>
                    <button type="button" @click="typeOpen = !typeOpen; rarityOpen = false"
                        class="rounded-md bg-slate-800 px-4 py-2 text-sm font-semibold text-slate-100 hover:bg-slate-700">Добавить</button>
                    <div x-cloak x-show="typeOpen" x-transition class="no-scrollbar absolute left-0 top-full z-30 mt-2 max-h-64 w-56 overflow-y-auto rounded-lg border border-slate-600 bg-slate-900 p-2 shadow-xl">
                        <?php foreach ($typeNames as $type => $label): ?>
                            <label class="flex cursor-pointer items-center gap-2 rounded-md px-2 py-2 text-sm text-slate-200 hover:bg-slate-800">
                                <input type="checkbox" name="types[]" value="<?= esc($type) ?>" class="accent-indigo-500" <?= in_array($type, $filterTypes, true) ? 'checked' : '' ?>>
                                <?= esc($label) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="mt-2 flex flex-wrap justify-end gap-2">
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Обновить фильтры</button>
                <a href="/game/inventory" class="rounded-lg bg-slate-700 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-600">Сбросить фильтры</a>
            </div>
        </form>

        <?php if ($filterName !== '' || $filterRarities !== [] || $filterTypes !== []): ?>
            <div class="flex flex-wrap items-center gap-2 rounded-lg border border-emerald-900/60 bg-emerald-950/30 px-3 py-2 text-xs" aria-live="polite">
                <span class="font-semibold text-emerald-300">Активные фильтры:</span>
                <?php if ($filterName !== ''): ?><span class="rounded-full bg-slate-700 px-2.5 py-1 text-slate-100">Имя: <?= esc($filterName) ?></span><?php endif; ?>
                <?php foreach ($filterRarities as $rarity): ?>
                    <span class="rounded-full bg-slate-700 px-2.5 py-1 text-slate-100"><?= esc($rarityNames[$rarity] ?? $rarity) ?></span>
                <?php endforeach; ?>
                <?php foreach ($filterTypes as $type): ?>
                    <span class="rounded-full bg-slate-700 px-2.5 py-1 text-slate-100"><?= esc($typeNames[$type] ?? $type) ?></span>
                <?php endforeach; ?>
                <span class="text-slate-400">Найдено: <?= (int) $total ?></span>
            </div>
        <?php endif; ?>

        <div class="flex items-center justify-between text-xs text-slate-500 px-1">
            <span>Предметы</span>
            <span>Вы имеете <span class="text-slate-300" x-text="used"></span> / <?= (int) $limit ?> предметов</span>
        </div>

        <div x-show="selected.length > 0" x-cloak class="flex items-center gap-3 bg-slate-800 border border-slate-700 rounded-lg px-4 py-2 text-sm">
            <span class="text-slate-300">Выбрано: <span class="font-bold" x-text="selected.length"></span></span>
            <button type="button" @click="clearSelection()" class="text-slate-400 hover:text-white text-xs">Снять выбор</button>
            <button type="button" @click="sellSelected()" class="ml-auto px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-900 text-sm font-semibold inline-flex items-center gap-1.5"><img src="/img/misc/coin.png" class="w-4 h-4 shrink-0 object-contain" alt=""> Продать выбранное</button>
        </div>

        <div id="inventory-list" :class="pageBusy ? 'opacity-60 transition-opacity' : 'transition-opacity'">

        <table class="w-full text-sm">
            <thead>
                <tr class="text-slate-300 border-b border-slate-700">
                    <th class="py-2 pr-2 w-8">
                        <input type="checkbox" class="accent-emerald-500 cursor-pointer"
                            :checked="allSelected()" @change="toggleAll()" title="Выбрать всё">
                    </th>
                    <th class="py-2 pr-2 text-left w-16"><?= $sortLink('qty', 'Кол-во') ?></th>
                    <th class="py-2 pr-2 text-left"><?= $sortLink('name', 'Имя') ?></th>
                    <th class="py-2 pr-2 text-left w-20"><?= $sortLink('level', 'Уровень') ?></th>
                    <th class="py-2 pr-2 text-right w-28"><?= $sortLink('price', 'Ценность') ?></th>
                    <th class="py-2 pr-2 text-left w-28"><?= $sortLink('type', 'Тип') ?></th>
                    <th class="py-2 pr-2 text-left w-40"><?= $sortLink('stat', 'Статы') ?></th>
                    <th class="py-2 w-36"></th>
                </tr>
            </thead>
            <tbody>
            <template x-for="it in items" :key="it.inv_id">
                <tr class="border-b border-slate-800 hover:bg-slate-800/40"
                    :data-inv="it.inv_id"
                    :data-type="it.type"
                    :data-rarity="it.rarity">
                    <td class="py-2.5 pr-2">
                        <input type="checkbox" class="accent-emerald-500 cursor-pointer" :disabled="it.equipped === 1"
                            :checked="selected.includes(it.inv_id)"
                            @change="toggle(it.inv_id)">
                    </td>
                    <td class="py-2.5 pr-2">
                        <span class="inline-flex items-center gap-1">
                            <template x-if="it.icon">
                                <img :src="it.icon || '/img/misc/bag.png'" class="w-6 h-6 object-contain" alt="">
                            </template>
                            <template x-if="!it.icon">
                                <template x-if="String(it.emoji || '').startsWith('/')">
                                    <img :src="it.emoji" class="w-6 h-6 object-contain" alt="">
                                </template>
                                <template x-if="!String(it.emoji || '').startsWith('/')">
                                    <span class="text-xl" x-text="it.emoji"></span>
                                </template>
                            </template>
                            <span class="text-xs bg-slate-700 rounded px-1.5 py-0.5 text-slate-300" x-text="'x' + it.quantity"></span>
                        </span>
                    </td>
                    <td class="py-2.5 pr-2">
                        <button type="button" class="font-semibold text-left hover:underline" :class="it.rarityClass" @click="openItem(it)" x-text="it.name"></button>
                        <span x-show="it.equipped === 1" class="text-xs text-emerald-400 ml-1">✓ надето</span>
                        <span x-show="it.is_locked === 1" class="text-xs text-amber-400 ml-1" title="Предмет заблокирован">🔒</span>
                    </td>
                    <td class="py-2.5 pr-2" :class="it.levelLow ? 'text-red-400 font-semibold' : 'text-slate-300'"
                        :title="it.levelLow ? 'Уровень персонажа ниже требуемого' : ''"
                        x-text="it.item_level > 0 ? ('Ур. ' + it.item_level) : '—'"></td>
                    <td class="py-2.5 pr-2 text-right text-amber-400"><img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="золото"> <span x-text="fmtNumber(it.price)"></span></td>
                    <td class="py-2.5 pr-2 text-slate-300" x-text="it.typeName"></td>
                    <td class="py-2.5 pr-2 text-slate-300">
                        <template x-if="it.type === 'consumable'">
                            <span x-text="'+' + it.value + (it.stat === 'hp' ? ' HP' : ' энергии')"></span>
                        </template>
                        <template x-if="it.type === 'pickaxe' || it.type === 'tool'">
                            <span class="inline-flex items-center gap-1">Добыча: <span x-text="it.value"></span> руды</span>
                        </template>
                        <template x-if="it.type === 'material'">
                            <span>—</span>
                        </template>
                        <template x-if="!['consumable', 'pickaxe', 'tool', 'material'].includes(it.type)">
                            <span class="inline-flex items-center gap-1">
                                <span x-text="'+' + it.rolled_value"></span>
                                <template x-if="it.stat === 'attack'"><img src="/img/misc/fight.png" class="w-3.5 h-3.5 shrink-0 object-contain" alt="атака"> атаки</template>
                                <template x-if="it.stat !== 'attack'"><img src="/img/equipment/Iron%20Armor.png" class="w-3.5 h-3.5 shrink-0 object-contain" alt="защита"> защиты</template>
                                <template x-if="it.cmp === 'up'"><svg class="inline w-3 h-3 align-middle text-emerald-400 font-bold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"></polyline></svg></template>
                                <template x-if="it.cmp === 'down'"><svg class="inline w-3 h-3 align-middle text-red-400 font-bold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg></template>
                                <template x-if="it.cmp === 'equal'"><span class="text-slate-500 font-bold">=</span></template>
                            </span>
                        </template>
                    </td>
                    <td class="py-2.5 text-right">
                        <template x-if="it.type === 'consumable'">
                            <button type="button" data-action="use" :data-inv="it.inv_id" class="px-3 py-1.5 rounded-lg bg-sky-500 hover:bg-sky-600 text-white text-sm font-semibold">Использовать</button>
                        </template>
                        <template x-if="it.type !== 'consumable' && it.type !== 'material' && it.equipped === 1">
                            <button type="button" data-action="unequip" :data-inv="it.inv_id" class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-100 text-sm font-semibold">Снять</button>
                        </template>
                        <template x-if="it.type === 'material'">
                            <div class="relative inline-block" :class="openDropdownId === it.inv_id ? 'relative z-30' : 'relative z-10'" @click.outside="if (openDropdownId === it.inv_id) openDropdownId = null">
                                <div class="flex rounded-lg overflow-hidden">
                                    <button type="button" data-action="store" :data-inv="it.inv_id" :data-qty="it.quantity" class="px-3 py-1.5 whitespace-nowrap bg-sky-700 hover:bg-sky-600 text-white text-sm font-semibold rounded-l-lg">В хранилище</button>
                                    <button type="button" @click.stop="openDropdownId = (openDropdownId === it.inv_id ? null : it.inv_id)" class="px-2 py-1.5 bg-sky-600 hover:bg-sky-700 text-slate-100 text-sm font-semibold rounded-r-lg border-l border-sky-800/60"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg></button>
                                </div>
                                <div x-show="openDropdownId === it.inv_id" x-cloak class="absolute right-0 mt-1 w-64 bg-slate-700 border border-slate-600 rounded-lg shadow-xl z-40 py-1">
                                    <button type="button"
                                        data-action="sell"
                                        :data-inv="it.inv_id"
                                        :data-name="it.name"
                                        :data-price="it.price"
                                        :data-rarity="it.rarity"
                                        :data-qty="it.quantity"
                                        class="w-full text-left px-4 py-2 text-sm text-amber-300 hover:bg-slate-600 flex items-center gap-2">
                                        <img src="<?= base_url('img/misc/coin.png') ?>" class="w-4 h-4 inline-block align-text-bottom" alt="Золото"> Продать за <span class="font-semibold" x-text="fmtNumber(it.price)"></span>
                                    </button>
                                    <button type="button"
                                        data-action="market"
                                        :data-inv="it.inv_id"
                                        :disabled="!canSell(it)"
                                        :title="it.is_locked === 1 ? 'Предмет заблокирован' : 'Выставить предмет на рынок игроков'"
                                        class="w-full text-left px-4 py-2 text-sm text-emerald-300 hover:bg-slate-600 flex items-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent">
                                        <img src="<?= base_url('img/misc/bag.png') ?>" class="w-4 h-4 inline-block align-text-bottom object-contain" alt=""> Выставить на рынок
                                    </button>
                                </div>
                            </div>
                        </template>
                        <template x-if="it.type !== 'consumable' && it.type !== 'material' && it.equipped === 0">
                            <div class="relative inline-block" :class="openDropdownId === it.inv_id ? 'relative z-30' : 'relative z-10'" @click.outside="if (openDropdownId === it.inv_id) openDropdownId = null">
                                <div class="flex rounded-lg overflow-hidden">
                                    <button type="button" data-action="equip" :data-inv="it.inv_id" class="px-3 py-1.5 bg-emerald-500 hover:bg-emerald-600 text-slate-900 text-sm font-semibold rounded-l-lg">Надеть</button>
                                    <button type="button" @click.stop="openDropdownId = (openDropdownId === it.inv_id ? null : it.inv_id)" class="px-2 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-slate-100 text-sm font-semibold rounded-r-lg border-l border-emerald-700/50"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg></button>
                                </div>
                                <div x-show="openDropdownId === it.inv_id" x-cloak class="absolute right-0 mt-1 w-56 bg-slate-700 border border-slate-600 rounded-lg shadow-xl z-40 py-1">
                                    <button type="button"
                                        data-action="store"
                                        :data-inv="it.inv_id"
                                        :data-qty="it.quantity"
                                        class="w-full text-left px-4 py-2 text-sm text-sky-300 hover:bg-slate-600 flex items-center gap-2 rounded-lg transition-colors">
                                        Переместить в хранилище
                                    </button>
                                    <button type="button"
                                        data-action="sell"
                                        :data-inv="it.inv_id"
                                        :data-name="it.name"
                                        :data-price="it.price"
                                        :data-rarity="it.rarity"
                                        :data-qty="it.quantity"
                                        class="w-full text-left px-4 py-2 text-sm text-amber-300 hover:bg-slate-600 flex items-center gap-2">
                                        <img src="<?= base_url('img/misc/coin.png') ?>" class="w-4 h-4 inline-block align-text-bottom" alt="Золото"> Продать за <span class="font-semibold" x-text="fmtNumber(it.price)"></span>
                                    </button>
                                    <button type="button"
                                        data-action="market"
                                        :data-inv="it.inv_id"
                                        :disabled="!canSell(it)"
                                        :title="it.is_locked === 1 ? 'Предмет заблокирован' : 'Выставить предмет на рынок игроков'"
                                        class="w-full text-left px-4 py-2 text-sm text-emerald-300 hover:bg-slate-600 flex items-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:bg-transparent">
                                        <img src="<?= base_url('img/misc/bag.png') ?>" class="w-4 h-4 inline-block align-text-bottom object-contain" alt=""> Выставить на рынок
                                    </button>
                                </div>
                            </div>
                        </template>
                    </td>
                </tr>
            </template>
            </tbody>
        </table>

        <!-- Пагинация: 25 предметов на страницу -->
        <div x-show="totalPages > 1" x-cloak class="mt-4 flex flex-wrap items-center justify-center gap-2">
            <button type="button" @click="goPage(page - 1)"
                :disabled="page <= 1 || pageBusy"
                class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">                <svg class="inline w-3 h-3 align-middle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 6 12 12 18 18"></polyline></svg> Назад</button>
            <span class="text-sm text-slate-400"><span x-text="page"></span> / <span x-text="totalPages"></span></span>
            <button type="button" @click="goPage(page + 1)"
                :disabled="page >= totalPages || pageBusy"
                class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">Вперёд                 <svg class="inline w-3 h-3 align-middle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 18 12 12 6 6"></polyline></svg></button>
            <span class="w-full text-center text-xs text-slate-500">Показано <span x-text="totalItems ? (from + '–' + to) : '0'"></span> из <span x-text="totalItems"></span></span>
        </div>

        <p x-show="!items.length" class="text-center py-8 text-slate-500">Ничего не найдено по выбранным фильтрам.</p>
        </div>

    </div>

    <!-- Подвкладка «Экипировано» -->
    <div x-show="view === 'equipped'" x-cloak class="space-y-6">
        <p class="text-sm text-slate-400">Экипированные предметы числятся на тебе и не занимают место в сумке.</p>
        <?php if (empty($equippedItems)): ?>
            <p class="text-center py-8 text-slate-500">Ничего не надето.</p>
        <?php else: ?>
        <table class="w-full text-sm">
            <thead>
                <tr class="text-slate-300 border-b border-slate-700">
                    <th class="py-2 pr-2 text-left">Предмет</th>
                    <th class="py-2 pr-2 text-left w-32">Редкость</th>
                    <th class="py-2 pr-2 text-left w-28">Тип</th>
                    <th class="py-2 pr-2 text-left w-20">Уровень</th>
                    <th class="py-2 pr-2 text-left">Статы</th>
                    <th class="py-2 w-28"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($equippedItems as $it): ?>
                <?php $rc = $rarityColorMap[$it->rarity] ?? 'text-slate-300'; ?>
                <tr class="border-b border-slate-800 hover:bg-slate-800/40" data-inv="<?= (int) $it->inv_id ?>">
                    <td class="py-2.5 pr-2">
                        <span class="inline-flex items-center gap-1">
                            <?= $icon($it->emoji, $it->type ?? '') ?>
                            <span class="font-semibold <?= $rc ?>"><?= esc($it->name) ?></span>
                        </span>
                    </td>
                    <td class="py-2.5 pr-2 <?= esc($rc) ?>"><?= esc($rarityNames[$it->rarity] ?? $it->rarity) ?></td>
                    <td class="py-2.5 pr-2 text-slate-300"><?= esc($typeNames[$it->type] ?? $it->type) ?></td>
                    <td class="py-2.5 pr-2 text-slate-300"><?= ((int) ($it->item_level ?? 0)) > 0 ? 'Ур. ' . (int) $it->item_level : '—' ?></td>
                    <td class="py-2.5 pr-2 text-slate-300">
                        <?php $eqValue = (int) ($it->rolled_value ?? 0) ?: (int) $it->value; ?>
                        <?php if ($it->type === 'pickaxe' || $it->type === 'tool'): ?>
                            <span class="inline-flex items-center gap-1">Добыча: +<?= (int) $it->value ?> <img src="/img/ores/copper_ore.png" class="w-3.5 h-3.5 shrink-0 object-contain" alt="руда"> руды</span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1">+<?= $eqValue ?> <?php if ($it->stat === 'attack'): ?><img src="/img/misc/fight.png" class="w-3.5 h-3.5 shrink-0 object-contain" alt="атака"> атаки<?php else: ?><img src="/img/equipment/Iron%20Armor.png" class="w-3.5 h-3.5 shrink-0 object-contain" alt="защита"> защиты<?php endif; ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="py-2.5 text-right">
                        <button type="button" data-action="unequip" class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-100 text-sm font-semibold">Снять</button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <!-- Модалка предмета (инспекция из инвентаря) -->
    <div x-show="itemOpen" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center bg-black/70 p-4" @click.self="itemOpen = false">
        <div x-show="itemOpen" x-transition class="w-full max-w-lg rounded-2xl border border-neutral-700 bg-[#171717] p-6 text-slate-200">
        <template x-if="item">
            <div class="space-y-4">
                <div class="flex items-center gap-3">
                    <template x-if="item.icon"><img :src="item.icon" class="h-14 w-14 object-contain" alt=""></template>
                    <template x-if="!item.icon"><span class="text-3xl" x-text="item.emoji"></span></template>
                    <div class="min-w-0">
                        <p class="font-bold text-lg" :class="item.rarityClass" x-text="item.name"></p>
                        <p class="text-xs text-slate-500" x-text="item.rarity + ' · ' + item.typeName"></p>
                    </div>
                </div>

                <div>
                    <p class="text-xs uppercase tracking-wider text-slate-500">Описание</p>
                    <p class="text-sm text-slate-300" x-text="item.description || 'Описание отсутствует.'"></p>
                </div>

                <div class="grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-lg bg-neutral-800/70 p-2.5"><p class="text-xs text-slate-500">Тип</p><p x-text="item.typeName"></p></div>
                    <div class="rounded-lg bg-neutral-800/70 p-2.5"><p class="text-xs text-slate-500">Базовая цена NPC</p><p class="text-amber-300" x-text="item.price"></p></div>
                    <div class="rounded-lg bg-neutral-800/70 p-2.5"><p class="text-xs text-slate-500">Уровень</p><p x-text="item.item_level > 0 ? ('Ур. ' + item.item_level) : '—'"></p></div>
                    <div class="rounded-lg bg-neutral-800/70 p-2.5"><p class="text-xs text-slate-500">В обращении</p><p x-text="itemStats ? itemStats.circulation : '…'"></p></div>
                    <div class="rounded-lg bg-neutral-800/70 p-2.5"><p class="text-xs text-slate-500">У вас</p><p x-text="item.quantity"></p></div>
                    <div class="rounded-lg bg-neutral-800/70 p-2.5"><p class="text-xs text-slate-500">Рыночная стоимость</p>
                        <p class="text-amber-300" x-text="itemStats && itemStats.market_count > 0 ? ('от ' + itemStats.market_min + ' до ' + itemStats.market_max) : 'Нет лотов'"></p>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a :href="'/item/inspect/' + item.item_id" class="rounded-lg bg-slate-700 hover:bg-slate-600 px-3 py-2 text-xs font-semibold text-white">Осмотреть</a>
                    <a :href="'/market/listings?item_id=' + item.item_id" class="rounded-lg bg-slate-700 hover:bg-slate-600 px-3 py-2 text-xs font-semibold text-white">Найти на рынке</a>
                    <button type="button" x-show="canSell(item)" @click="openSellModal(item)" class="rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] px-3 py-2 text-xs font-bold text-neutral-900">Выставить на рынок</button>
                    <button type="button" x-show="item.equipped === 0" @click="toggleLock(item)" class="rounded-lg bg-neutral-700 hover:bg-neutral-600 px-3 py-2 text-xs font-semibold text-white">
                        <span x-text="item.is_locked === 1 ? 'Разблокировать предмет' : 'Заблокировать предмет'"></span>
                    </button>
                    <button type="button" @click="itemOpen = false" class="ml-auto rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-2 text-xs font-semibold text-slate-300">Закрыть</button>
                </div>
            </div>
        </template>
    </div>
    </div>
    <!-- Модалка «Выставить на рынок» (SimpleMMO) -->
    <div x-show="sellOpen" x-cloak class="fixed inset-0 z-[130] flex items-center justify-center bg-black/75 p-4" @click.self="sellOpen = false">
    <div x-show="sellOpen" x-transition class="w-full max-w-md rounded-2xl border border-neutral-700 bg-[#141414] p-6 text-slate-200">
    <template x-if="sellItem">
        <div class="space-y-4">
            <!-- Шапка: иконка + название -->
            <div class="flex items-center gap-3">
                <template x-if="sellItem.icon"><img :src="sellItem.icon" class="h-12 w-12 shrink-0 object-contain" alt=""></template>
                <template x-if="!sellItem.icon"><span class="text-3xl" x-text="sellItem.emoji"></span></template>
                <div class="min-w-0">
                    <p class="text-xs uppercase tracking-wider text-slate-500">Выставить</p>
                    <p class="truncate font-bold text-lg" :class="sellItem.rarityClass" x-text="sellItem.name"></p>
                    <p class="text-xs text-slate-500" x-text="'В сумке: ' + sellItem.quantity + ' · ' + sellItem.typeName + (sellItem.item_level > 0 ? (' · Ур. ' + sellItem.item_level) : '')"></p>
                </div>
            </div>

            <!-- Рыночная сводка за 30 дней -->
            <div class="rounded-lg border border-neutral-800 bg-neutral-900/70 p-3">
                <div class="mb-2 flex items-center justify-between">
                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-400">Рынок · 30 дней</p>
                    <p class="text-[11px] text-slate-500" x-text="sellStatsLoading ? 'Загрузка...' : ((sellStats && sellStats.has_data) ? ('сделок: ' + sellStats.deals) : '')"></p>
                </div>
                <template x-if="sellStats && sellStats.has_data">
                    <div class="grid grid-cols-3 gap-2 text-center text-sm">
                        <div>
                            <p class="text-[11px] text-slate-500">Средняя цена</p>
                            <p class="inline-flex items-center gap-1 font-semibold text-amber-300"><img src="/img/misc/coin.png" class="h-3.5 w-3.5 shrink-0 object-contain" alt=""><span x-text="fmtNumber(sellStats.avg_price)"></span></p>
                        </div>
                        <div>
                            <p class="text-[11px] text-slate-500">Минимальная</p>
                            <p class="inline-flex items-center gap-1 font-semibold text-emerald-300"><img src="/img/misc/coin.png" class="h-3.5 w-3.5 shrink-0 object-contain" alt=""><span x-text="fmtNumber(sellStats.min_price)"></span></p>
                        </div>
                        <div>
                            <p class="text-[11px] text-slate-500">Максимальная</p>
                            <p class="inline-flex items-center gap-1 font-semibold text-rose-300"><img src="/img/misc/coin.png" class="h-3.5 w-3.5 shrink-0 object-contain" alt=""><span x-text="fmtNumber(sellStats.max_price)"></span></p>
                        </div>
                    </div>
                </template>
                <template x-if="sellStats && !sellStats.has_data">
                    <p class="py-1 text-center text-xs text-slate-500">Нет данных</p>
                </template>
                <template x-if="!sellStats">
                    <p class="py-1 text-center text-xs text-slate-500" x-text="sellStatsLoading ? 'Загружаем статистику цен...' : 'Нет данных'"></p>
                </template>
                <p x-show="sellStats && sellStats.has_data" class="mt-2 text-center text-[11px] text-slate-500">за последние 30 дней</p>
            </div>

            <!-- Поля ввода -->
            <div class="space-y-3">
                <div>
                    <label class="mb-1 block text-xs text-slate-300">Количество</label>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="stepSellQty(-1)" :disabled="sellQty <= 1"
                            class="h-9 w-9 shrink-0 rounded-md border border-neutral-700 bg-neutral-900 text-lg font-bold text-slate-300 hover:bg-neutral-800 disabled:opacity-40 disabled:cursor-not-allowed">−</button>
                        <input x-model.number="sellQty" @change="sellQtyClamp()" @input="sellQtyClamp()" type="number" min="1" :max="sellMaxQty" inputmode="numeric"
                            class="w-full appearance-none rounded-md border border-neutral-700 bg-neutral-900 px-3 py-2 text-center text-white focus:border-amber-500 focus:outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                        <button type="button" @click="stepSellQty(1)" :disabled="sellQty >= sellMaxQty"
                            class="h-9 w-9 shrink-0 rounded-md border border-neutral-700 bg-neutral-900 text-lg font-bold text-slate-300 hover:bg-neutral-800 disabled:opacity-40 disabled:cursor-not-allowed">+</button>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-500">За один раз можно выставить до <span x-text="sellMaxQty"></span> шт.</p>
                    <p x-show="sellIsInstance && sellMaxQty > 1" x-cloak class="mt-0.5 text-[11px] text-emerald-400/80">Каждая единица экипировки выставляется отдельным лотом.</p>
                </div>
                <div>
                    <label class="mb-1 block text-xs text-slate-300">Цена за 1 шт.</label>
                    <div class="flex items-center overflow-hidden rounded-md border border-neutral-700 bg-neutral-900 focus-within:border-amber-500">
                        <span class="flex items-center px-3 py-2 text-amber-300"><img src="/img/misc/coin.png" class="h-4 w-4 shrink-0 object-contain" alt=""></span>
                        <input :value="sellPrice" @input="onSellPriceInput($event)" type="text" inputmode="numeric" placeholder="0"
                            class="w-full bg-transparent py-2 pr-3 text-white placeholder:text-slate-600 focus:outline-none">
                    </div>
                </div>
            </div>

            <!-- Настройка выплаты -->
            <label class="flex cursor-pointer items-center justify-between rounded-lg border border-neutral-700 bg-neutral-800/50 px-3 py-2.5 text-sm">
                <span>
                    <span class="block">Зачислить золото в банк</span>
                    <span class="block text-[11px] text-amber-400">+2.5% комиссия</span>
                </span>
                <span class="relative inline-flex h-6 w-11 shrink-0 items-center">
                    <input type="checkbox" x-model="sellToBank" class="peer sr-only">
                    <span class="h-6 w-11 rounded-full bg-neutral-700 transition-colors peer-checked:bg-emerald-600"></span>
                    <span class="pointer-events-none absolute left-0.5 h-5 w-5 rounded-full bg-white transition-transform peer-checked:translate-x-5"></span>
                </span>
            </label>

            <p class="text-xs text-slate-400">
                Вы получите:
                <span class="inline-flex items-center gap-1 font-semibold text-amber-300"><img src="/img/misc/coin.png" class="h-3.5 w-3.5 shrink-0 object-contain" alt=""><span x-text="fmtNumber(sellNetTotal)"></span></span>
                <span x-show="sellToBank" class="text-slate-500">(после комиссии, на банковский счёт)</span>
                <span x-show="!sellToBank" x-cloak class="text-slate-500">(в кошелёк, без комиссии)</span>
                <span class="block text-[11px] text-slate-500" x-show="sellQty > 1" x-cloak>за <span x-text="sellQty"></span> шт.</span>
            </p>

            <!-- Кнопки -->
            <div class="flex gap-2">
                <button type="button" @click="submitSell()" :disabled="selling"
                    class="flex-1 rounded-lg bg-[#f8b896] px-4 py-2.5 text-sm font-bold text-neutral-900 transition-colors hover:bg-[#f5a67c] disabled:opacity-60">
                    <span x-show="!selling">Выставить предмет</span>
                    <span x-show="selling" x-cloak>Выставляем...</span>
                </button>
                <button type="button" @click="sellOpen = false" class="rounded-lg bg-slate-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-slate-600">Отмена</button>
            </div>
        </div>
    </template>
    </div>
    </div>
    </div>
    <?php endif; ?>
<style>[x-cloak]{display:none !important}</style>

<script>
function inventoryPage(sellableIds = [], initial = {}) {
    return {
        view: 'bag',
        openDropdownId: null,
        sellableIds: sellableIds,
        selected: [],
        // Серверная пагинация: 25 предметов на страницу
        items: initial.items || [],
        page: initial.page || 1,
        totalPages: initial.totalPages || 1,
        totalItems: initial.total || 0,
        perPage: initial.perPage || 25,
        from: initial.from || 0,
        to: initial.to || 0,
        used: initial.used || 0,
        pageBusy: false,

        // Модалка предмета + выставление на рынок
        itemOpen: false,
        item: null,
        itemStats: null,
        // Модалка «Выставить на рынок» (SimpleMMO)
        sellOpen: false,
        sellItem: null,
        sellQty: 1,
        sellPrice: '',
        sellToBank: false,
        selling: false,
        sellStats: null,
        sellStatsLoading: false,
        sellMaxQty: 1,
        readonlyMaxQty: 20,
        sellIsInstance: false,

        fmtNumber(n) {
            return window.Game && Game.fmt ? Game.fmt(n) : String(Math.floor(Number(n) || 0));
        },

        /** Цена за 1 шт. для предзаполнения: средняя за 30 дней, иначе товарная цена. */
        suggestedPrice() {
            const st = this.sellStats;
            if (st && st.has_data && Number(st.avg_price) > 0) return Math.floor(Number(st.avg_price));
            return Math.max(1, Math.floor(Number(this.sellItem && this.sellItem.price) || 1));
        },

        async openItem(it) {
            this.item = it;
            this.itemStats = null;
            this.itemOpen = true;
            this.openDropdownId = null;
            const data = await Game.get('/item/stats/' + it.item_id);
            if (data && data.success && this.item && this.item.inv_id === it.inv_id) {
                this.itemStats = data;
            }
        },

        async toggleLock(it) {
            const data = await Game.post('/inventory/toggle-lock', { inv_id: it.inv_id });
            if (data._blocked) return;
            Game.toast(data.message, data.success ? 'success' : 'error');
            if (data.success) {
                if (this.item && this.item.inv_id === it.inv_id) this.item.is_locked = data.locked ? 1 : 0;
                await this.refreshAfterAction(0);
            }
        },

        /** Может ли предмет быть выставлен на рынок (не надет и не заблокирован). */
        canSell(it) {
            return !! it && Number(it.equipped) === 0 && Number(it.is_locked) === 0;
        },

        /** Открыть модалку выставления на рынок и подтянуть статистику цен за 30 дней. */
        openSellModal(it) {
            if (! this.canSell(it)) {
                Game.toast('Снимите или разблокируйте предмет перед выставлением', 'error');
                return;
            }
            this.sellItem = it;
            this.sellMaxQty = Math.max(1, Math.min(Number(it.quantity) || 1, this.readonlyMaxQty));
            this.sellIsInstance = this.isInstanceItem(it);
            this.sellQty = 1;
            this.sellPrice = String(Math.max(1, Math.floor(Number(it.price) || 1)));
            this.sellToBank = false;
            this.sellStats = null;
            this.itemOpen = false;
            this.openDropdownId = null;
            this.sellOpen = true;
            this.loadSellStats(it.item_id);
        },

        /** GET /item/priceStats/{id}?days=30 — средняя/мин/макс цена сделок. */
        async loadSellStats(itemId) {
            if (! itemId) return;
            this.sellStatsLoading = true;
            try {
                const data = await Game.get('/item/priceStats/' + itemId + '?days=30');
                if (data && data.success && this.sellItem && Number(this.sellItem.item_id) === Number(itemId)) {
                    this.sellStats = data;
                    // Предзаполняем «Цену за 1 шт.» средней ценой, если пользователь ещё не вводил свою.
                    if (! this.sellPrice || String(this.sellPrice) === String(Math.max(1, Math.floor(Number(this.sellItem.price) || 1)))) {
                        this.sellPrice = String(this.suggestedPrice());
                    }
                }
            } finally {
                this.sellStatsLoading = false;
            }
        },

        /** Экипировка/инструмент: каждый экземпляр — отдельный лот на рынке. */
        isInstanceItem(it) {
            if (! it) return false;
            return ! ['consumable', 'material', 'ore', 'pet', 'chest'].includes(String(it.type));
        },

        /** Ограничение количества: 1..min(quantity, 20). */
        sellQtyClamp() {
            const max = Math.max(1, this.sellMaxQty || 1);
            const qty = Math.floor(Number(this.sellQty) || 1);
            this.sellQty = Math.min(max, Math.max(1, qty));
        },

        /** Кнопки «−» / «+» у поля количества. */
        stepSellQty(delta) {
            const max = Math.max(1, this.sellMaxQty || 1);
            const next = Math.floor(Number(this.sellQty) || 1) + Number(delta || 0);
            this.sellQty = Math.min(max, Math.max(1, next));
        },

        /** Поле цены с монетой слева: только цифры (до 12 знаков). */
        onSellPriceInput(event) {
            const digits = String(event.target.value || '').replace(/[^\d]/g, '').slice(0, 12);
            event.target.value = digits;
            this.sellPrice = digits;
        },

        /** Сколько продавец получит с учётом комиссии банка 2.5%. */
        get sellNetTotal() {
            const base = (Math.floor(Number(this.sellPrice) || 0)) * (Math.floor(Number(this.sellQty) || 0) || 0);
            if (this.sellToBank) return Math.max(0, base - Math.ceil(base * 0.025));
            return base;
        },

        async submitSell() {
            if (! this.sellItem || this.selling) return;
            const price = Math.floor(Number(this.sellPrice) || 0);
            if (price < 1) { Game.toast('Укажите цену за 1 шт. больше нуля', 'error'); return; }
            if (price > 1000000000000) { Game.toast('Слишком большая цена', 'error'); return; }
            this.sellQtyClamp();

            this.selling = true;
            try {
                const data = await Game.post('/market/list', {
                    inv_id: this.sellItem.inv_id,
                    price: price,
                    quantity: Math.floor(Number(this.sellQty) || 1),
                    payout_to_bank: this.sellToBank ? 1 : 0,
                });
                if (data._blocked) return;
                Game.toast(data.message, data.success ? 'success' : 'error');
                if (data.success) {
                    const invId = Number(this.sellItem.inv_id);
                    // Сервер вернул фактически выставленное количество (может быть меньше введённого).
                    const listed  = Math.max(1, Math.floor(Number(data.quantity) || Number(this.sellQty) || 1));
                    const soldAll = listed >= Number(this.sellItem.quantity);
                    this.sellOpen = false;
                    this.itemOpen = false;
                    this.sellItem = null;
                    if (data.state) Game.updateState(data.state);
                    await this.refreshAfterAction(soldAll ? invId : 0);
                }
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.selling = false;
            }
        },


        /** Перезапросить страницу инвентаря без перезагрузки (фильтры/сортировка — из URL). */
        async goPage(target) {
            const p = Math.max(1, Math.min(this.totalPages || 1, parseInt(target, 10) || 1));
            if (this.pageBusy || (p === this.page && this.items.length)) return;

            this.pageBusy = true;
            try {
                const params = new URLSearchParams(window.location.search);
                params.set('page', String(p));
                const data = await Game.get('/game/inventoryItems?' + params.toString());
                if (data && data.success) {
                    this.applyPage(data);
                    const url = new URL(window.location.href);
                    url.searchParams.set('page', String(this.page));
                    window.history.replaceState({}, '', url.toString());
                } else if (data && data.message) {
                    Game.toast(data.message, 'error');
                }
            } finally {
                this.pageBusy = false;
            }

            // Плавная прокрутка к началу списка (полезно на мобильных)
            const anchor = document.getElementById('inventory-list');
            if (anchor && typeof anchor.scrollIntoView === 'function') {
                anchor.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        },

        /** Применить ответ /game/inventoryItems к таблице. */
        applyPage(data) {
            this.items = data.items || [];
            this.page = data.page || 1;
            this.totalPages = Math.max(1, data.total_pages || 1);
            this.totalItems = data.total_items || 0;
            this.from = data.from || 0;
            this.to = data.to || 0;
            if (data.used !== undefined) this.used = data.used;
            this.sellableIds = this.items.filter((it) => Number(it.equipped) === 0).map((it) => Number(it.inv_id));
            // Выбор сбрасывается: на новой странице других предметов
            this.selected = [];
        },

        /** После действия с предметом: если страница опустела — перейти на предыдущую, иначе обновить её. */
        async refreshAfterAction(removedId = 0) {
            const id = Number(removedId) || 0;
            if (id > 0) {
                this.selected = this.selected.filter((s) => Number(s) !== id);
            }
            const { api } = window.InventoryActions || {};
            if (!api) {
                window.location.reload();
                return;
            }
            const params = new URLSearchParams(window.location.search);
            params.set('page', String(this.page));
            const data = await Game.get(api + '?' + params.toString());
            if (!data || !data.success) {
                window.location.reload();
                return;
            }
            const stillOnPage = (data.items || []).some((it) => id === 0 || Number(it.inv_id) === id);
            if (this.items.length === 1 && !stillOnPage && this.page > 1) {
                // Удалили/использовали последний предмет страницы — шагаем назад
                this.totalPages = Math.max(1, data.total_pages || 1);
                await this.goPage(this.page - 1);
                return;
            }
            if ((data.total_pages || 1) < this.page) {
                this.totalPages = Math.max(1, data.total_pages || 1);
                await this.goPage(this.totalPages);
                return;
            }
            this.applyPage(data);
        },

        allSelected() {
            return this.sellableIds.length > 0 && this.sellableIds.every((id) => this.selected.includes(id));
        },

        toggleAll() {
            if (this.allSelected()) {
                this.selected = [];
            } else {
                this.selected = [...this.sellableIds];
            }
        },

        toggle(id) {
            const i = this.selected.indexOf(id);
            if (i >= 0) this.selected.splice(i, 1);
            else this.selected.push(id);
        },

        clearSelection() {
            this.selected = [];
        },

        async sellSelected() {
            if (this.selected.length === 0) return;

            const c = await Swal.fire({
                title: 'Продать выбранное?',
                text: 'Позиций: ' + this.selected.length + '. Надетые предметы будут пропущены.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Продать',
                cancelButtonText: 'Отмена',
            });
            if (!c.isConfirmed) return;

            try {
                const data = await Game.post('/game/sellSelected', { ids: this.selected.join(',') });
                Game.toast(data.message, data.success ? 'success' : 'error');
                if (data.success) {
                    this.selected = [];
                    await this.refreshAfterAction(0);
                }
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            }
        },

        /**
         * Начальная инициализация компонента (вызывается Alpine при старте).
         * Ошибки больше не могут «кинуть» весь компонент — свойства объявлены явно.
         */
        init() {
            if (! Array.isArray(this.items)) this.items = [];
            if (! Array.isArray(this.selected)) this.selected = [];
            if (! Array.isArray(this.sellableIds)) this.sellableIds = [];
            if (this.view !== 'equipped') this.view = 'bag';
            this.openDropdownId = null;
        },

    };
}

// Действия предметов — через общий Game.post (делегирование: строки рендерит Alpine)
(function () {
    const api = '/game/inventoryItems';
    window.InventoryActions = { api };

    const rarityColors = {
        common: '#cbd5e1', uncommon: '#86efac', rare: '#7dd3fc',
        elite: '#9146ff', epic: '#ff69ff', legendary: '#fbbf24',
        celestial: '#b1eb34', exotic: '#b1eb34',
    };

    const urls = { use: '/game/use', equip: '/game/equip', unequip: '/game/unequip', sell: '/game/sell' };

    /** Доступ к Alpine-компоненту корня инвентаря (для обновления списка без перезагрузки). */
    function inventoryComponent() {
        const root = document.querySelector('[x-data^="inventoryPage("]');
        if (!root || !window.Alpine) return null;
        try { return Alpine.$data(root); } catch (e) { return null; }
    }

    async function refreshList(removedId) {
        const cmp = inventoryComponent();
        if (cmp && typeof cmp.refreshAfterAction === 'function') {
            await cmp.refreshAfterAction(removedId || 0);
        } else {
            window.location.reload();
        }
    }

    document.addEventListener('click', async function (event) {
        const btn = event.target.closest('[data-action]');
        if (!btn) return;
        // Заблокированный пункт меню (например, «Выставить на рынок» для надетого предмета).
        if (btn.disabled) return;

        const li = btn.closest('[data-inv]');
        if (!li) return;
        const invId = li.dataset.inv;
        const action = btn.dataset.action;

        if (action === 'sell') {
            // Название приходит из data-атрибута и вставляется в HTML модалки:
            // строгое экранирование исключает XSS через имя предмета.
            const escapeHtml = (str) => String(str == null ? '' : str).replace(/[&<>"']/g, (ch) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
            }[ch]));
            const name = escapeHtml(btn.dataset.name || 'предмет');
            const price = parseInt(btn.dataset.price || '0', 10);
            const qty = parseInt(btn.dataset.qty || '1', 10);
            const color = rarityColors[btn.dataset.rarity] || '#e2e8f0';

            const c = await Swal.fire({
                title: 'Быстрая продажа',
                html:
                    '<span style="color:' + color + ';font-weight:700">' + name + '</span>' +
                    '<p style="margin-top:8px;font-size:0.9em">Сколько продать? Ты получишь <b><img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="золото"> ' + price + '</b> за каждый предмет.</p>' +
                    '<div style="display:flex;gap:6px;justify-content:center;margin-top:12px;">' +
                        '<input id="sell-qty" type="number" min="1" max="' + qty + '" value="1" ' +
                            'style="width:110px;background:#0f172a;border:1px solid #475569;border-radius:8px;padding:8px 10px;color:#e2e8f0;text-align:center;font-size:1.1em;" />' +
                        '<button type="button" id="sell-all" ' +
                            'style="background:#334155;border:1px solid #475569;border-radius:8px;padding:8px 14px;color:#e2e8f0;font-weight:600;font-size:0.9em;">Все (' + qty + ')</button>' +
                    '</div>',
                showCancelButton: true,
                confirmButtonText: 'Продать',
                cancelButtonText: 'Отмена',
                didOpen: () => {
                    const input = document.getElementById('sell-qty');
                    input.focus();
                    input.select();
                    document.getElementById('sell-all').addEventListener('click', () => {
                        input.value = qty;
                        input.dispatchEvent(new Event('input'));
                    });
                },
                preConfirm: () => {
                    const val = parseInt(document.getElementById('sell-qty').value, 10);
                    if (!val || val < 1 || val > qty) {
                        Swal.showValidationMessage('Введи число от 1 до ' + qty);
                        return false;
                    }
                    return val;
                },
            });
            if (!c.isConfirmed) return;
            var sellQty = c.value;
        }

        // «Выставить на рынок» из выпадающего меню — открыть модалку выставления.
        if (action === 'market') {
            const cmp = inventoryComponent();
            if (! cmp) {
                window.location.href = '/market/listings';
                return;
            }
            const it = (cmp.items || []).find((row) => Number(row.inv_id) === Number(invId));
            if (! it) return;
            cmp.openSellModal(it);
            return;
        }

        if (action === 'store') {
            const qty = parseInt(btn.dataset.qty || '1', 10);
            const c = await Swal.fire({
                    title: 'Перемещение в хранилище',
                    html:
                        '<p style="margin-bottom:10px;font-size:0.9em">Сколько предметов переместить?</p>' +
                        '<div style="display:flex;gap:6px;justify-content:center;">' +
                            '<input id="store-qty" type="number" min="1" max="' + qty + '" value="1" ' +
                                'style="width:110px;background:#0f172a;border:1px solid #475569;border-radius:8px;padding:8px 10px;color:#e2e8f0;text-align:center;font-size:1.1em;" />' +
                            '<button type="button" id="store-all" ' +
                                'style="background:#334155;border:1px solid #475569;border-radius:8px;padding:8px 14px;color:#e2e8f0;font-weight:600;font-size:0.9em;">Все (' + qty + ')</button>' +
                        '</div>',
                    showCancelButton: true,
                    confirmButtonText: 'Переместить',
                    cancelButtonText: 'Отмена',
                    didOpen: () => {
                        const input = document.getElementById('store-qty');
                        input.focus();
                        input.select();
                        document.getElementById('store-all').addEventListener('click', () => {
                            input.value = qty;
                        });
                    },
                    preConfirm: () => {
                        const val = parseInt(document.getElementById('store-qty').value, 10);
                        if (!val || val < 1 || val > qty) {
                            Swal.showValidationMessage('Введи число от 1 до ' + qty);
                            return false;
                        }
                        return val;
                    },
            });
            if (!c.isConfirmed) return;
            const data = await Game.post('/game/moveItem', { direction: 'to_storage', id: invId, quantity: c.value });
            Game.toast(data.message, data.success ? 'success' : 'error');
            if (data.success) {
                // Обновляем список; если строка ушла целиком — сообщаем инвентарю, какой inv_id удалён.
                const movedAll = Number(c.value) >= qty;
                await refreshList(movedAll ? Number(invId) : 0);
            }
            return;
        }

        btn.disabled = true;
        try {
            const data = await Game.post(urls[action], { inv_id: invId, quantity: sellQty });
            Game.toast(data.message, data.success ? 'success' : 'error');
            if (data.success) {
                    // Виджет «Характеристики» в сайдбаре сразу получает итоговые статы.
                    if (data.state) Game.updateState(data.state);
                    // Удалился ли предмет из сумки полностью (расходник / продажа всей партии)
                    const rowQty = parseInt(li.dataset.qty || '1', 10);
                    const removed = action === 'use' || (action === 'sell' && Number(sellQty || 1) >= rowQty);
                    await refreshList(removed ? Number(invId) : 0);
                }
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            }
            btn.disabled = false;
    });
})();
</script>

<?= $this->endSection() ?>
