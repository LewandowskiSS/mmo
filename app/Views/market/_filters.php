<?php
/**
 * Левая панель фильтров рынка (общая для /market/listings и /market/my-listings).
 * Ожидает: $categories, $rarityNames, $filters, $scope ('listings'|'my').
 */
$scope = $scope ?? 'listings';
$filterIcon = [
    'all' => '/img/misc/bag.png', 'weapons' => '/img/weapons/iron_sword.png', 'armor' => '/img/armor/leather_armor.png',
    'helmets' => '/img/helmets/leather_helmet.png', 'boots' => '/img/boots/leather_boots.png',
    'gauntlets' => '/img/gloves/leather_gloves.png', 'shields' => '/img/shields/god_shield.png',
    'amulets' => '/img/amulets/lucky_amulet.png', 'potions' => '/img/misc/energy.png', 'foods' => '/img/misc/health_potion.png',
    'materials' => '/img/ores/copper_ore.png', 'specials' => '/img/tools/stone_pickaxe.png', 'other' => '/img/misc/chest.png',
];
?>
<div x-data="{ open: window.innerWidth >= 1024 }" class="space-y-3">
    <button type="button" @click="open = !open" class="lg:hidden w-full flex items-center justify-between rounded-lg border border-slate-700 bg-slate-800 px-4 py-2.5 text-sm font-semibold text-slate-100">
        <span>Фильтры</span>
        <svg :class="open ? 'rotate-180' : ''" class="w-4 h-4 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
    </button>

    <form x-show="open" method="get" action="/market/<?= $scope === 'my' ? 'my-listings' : 'listings' ?>"
        class="space-y-4 rounded-xl border border-slate-700 bg-slate-950/70 p-4 text-sm">

        <?php if (! empty($filters['item_id'])): ?>
            <div class="flex items-center gap-2 rounded-lg border border-indigo-500/40 bg-indigo-500/15 px-3 py-2 text-xs text-indigo-200">
                <span>Фильтр по предмету #<?= (int) $filters['item_id'] ?></span>
                <a href="/market/<?= $scope === 'my' ? 'my-listings' : 'listings' ?>" class="ml-auto inline-flex h-5 w-5 items-center justify-center rounded-full bg-indigo-500/30 hover:bg-indigo-500/50">×</a>
            </div>
        <?php endif; ?>
        <input type="hidden" name="item_id" value="<?= (int) ($filters['item_id'] ?? 0) ?>">

        <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Категории</p>
            <div class="space-y-1">
                <?php foreach ($categories as $slug => $def): ?>
                    <?php $catChecked = (($filters['category'] ?? '') === $slug || (empty($filters['category']) && $slug === 'all')); ?>
                    <label class="block cursor-pointer">
                        <input type="radio" name="category" value="<?= esc($slug) ?>" class="peer sr-only"
                            <?= $catChecked ? 'checked' : '' ?>>
                        <span class="flex items-center gap-2 rounded-lg border border-transparent px-2.5 py-2 text-sm text-slate-300 transition-colors hover:bg-slate-800 peer-checked:border-amber-500/60 peer-checked:bg-amber-500/15 peer-checked:text-white peer-checked:font-semibold">
                            <img src="<?= esc($filterIcon[$slug] ?? '/img/misc/bag.png') ?>" class="h-5 w-5 shrink-0 object-contain" alt="">
                            <span><?= esc($def['label']) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div>
            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Редкость</p>
            <div class="flex flex-wrap gap-1.5">
                <?php foreach ($rarityNames as $key => $name): ?>
                    <label class="cursor-pointer">
                        <input type="checkbox" name="rarities[]" value="<?= esc($key) ?>" class="peer sr-only"
                            <?= in_array($key, $filters['rarities'] ?? [], true) ? 'checked' : '' ?>>
                        <span class="rarity-<?= esc($key === 'ancient' ? 'ancient-textured' : $key) ?> inline-flex items-center rounded-full border border-neutral-700 bg-neutral-800/80 px-3 py-1 text-xs transition-colors hover:border-neutral-500 peer-checked:border-amber-500 peer-checked:bg-amber-500/20 peer-checked:ring-1 peer-checked:ring-amber-500/50"><?= esc($name) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <label class="block">
            <span class="mb-1 block text-xs text-slate-300">Название предмета</span>
            <input name="item_name" value="<?= esc($filters['item_name'] ?? '') ?>" type="search" placeholder="Например: Меч"
                class="w-full rounded-md border border-slate-700 bg-slate-800 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-amber-500 focus:outline-none">
        </label>

        <div class="grid grid-cols-2 gap-2">
            <label class="block">
                <span class="mb-1 block text-xs text-slate-300">Мин. уровень</span>
                <input name="level_min" value="<?= ((int) ($filters['level_min'] ?? 0)) ?: '' ?>" type="number" min="0" max="700" placeholder="От"
                    class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-amber-500 focus:outline-none">
            </label>
            <label class="block">
                <span class="mb-1 block text-xs text-slate-300">Макс. уровень</span>
                <input name="level_max" value="<?= ((int) ($filters['level_max'] ?? 0)) ?: '' ?>" type="number" min="0" max="700" placeholder="До"
                    class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-amber-500 focus:outline-none">
            </label>
            <label class="block">
                <span class="mb-1 block text-xs text-slate-300">Мин. цена</span>
                <input name="price_min" value="<?= ((int) ($filters['price_min'] ?? 0)) ?: '' ?>" type="number" min="0" placeholder="От"
                    class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-amber-500 focus:outline-none">
            </label>
            <label class="block">
                <span class="mb-1 block text-xs text-slate-300">Макс. цена</span>
                <input name="price_max" value="<?= ((int) ($filters['price_max'] ?? 0)) ?: '' ?>" type="number" min="0" placeholder="До"
                    class="w-full rounded-md border border-slate-700 bg-slate-800 px-2 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-amber-500 focus:outline-none">
            </label>
        </div>

        <div class="flex flex-col gap-2 pt-1">
            <button type="submit" class="rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] px-4 py-2 text-sm font-semibold text-neutral-900">Применить / Поиск</button>
            <a href="/market/<?= $scope === 'my' ? 'my-listings' : 'listings' ?>" class="rounded-lg bg-slate-700 hover:bg-slate-600 px-4 py-2 text-center text-sm font-semibold text-white">Сбросить</a>
        </div>
    </form>
</div>
