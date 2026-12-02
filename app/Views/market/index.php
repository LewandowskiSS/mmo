<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<?php
$catIcon = [
    'all'        => '/img/misc/bag.png',
    'weapons'    => '/img/weapons/iron_sword.png',
    'armor'      => '/img/armor/leather_armor.png',
    'helmets'    => '/img/helmets/leather_helmet.png',
    'boots'      => '/img/boots/leather_boots.png',
    'gauntlets'  => '/img/gloves/leather_gloves.png',
    'shields'    => '/img/shields/god_shield.png',
    'amulets'    => '/img/amulets/lucky_amulet.png',
    'potions'    => '/img/misc/energy.png',
    'foods'      => '/img/misc/health_potion.png',
    'materials'  => '/img/ores/copper_ore.png',
    'specials'   => '/img/tools/stone_pickaxe.png',
    'other'      => '/img/misc/chest.png',
];
?>

<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-400 mb-1"><a href="/" class="hover:text-white">Главная</a> / <a href="/town" class="hover:text-white">Город</a> / Рынок игроков</p>
            <h1 class="text-2xl font-bold flex items-center gap-2 whitespace-nowrap"><img src="/img/misc/shop.png" class="h-7 w-7 shrink-0 object-contain" alt="рынок"> Рынок игроков</h1>
        </div>
        <a href="/town" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0"><path d="M15 18l-6-6 6-6"/></svg> Назад
        </a>
    </div>

    <div class="relative overflow-hidden rounded-2xl border border-amber-700/50 bg-gradient-to-br from-amber-900/60 via-slate-800 to-slate-900">
        <div class="absolute -right-6 -top-8 opacity-10"><img src="/img/misc/shop.png" class="w-48 h-48 object-contain" alt=""></div>
        <div class="relative p-6 sm:p-8">
            <p class="text-sm uppercase tracking-widest text-amber-300">Площадь торговли</p>
            <h2 class="mt-2 text-2xl font-bold">Торгуй с другими игроками</h2>
            <p class="mt-2 max-w-xl text-sm text-slate-300">Покупай снаряжение дешевле магазина или выставляй свои предметы. Один клик на «Купить» — и предмет твой.</p>
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="/market/listings" class="px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold">Смотреть лоты</a>
                <a href="/game/inventory" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm font-semibold">Выставить предмет</a>
            </div>
        </div>
    </div>

    <!-- Ваш рынок -->
    <div>
        <p class="text-sm text-slate-400 mb-2">Ваш рынок</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <a href="/market/my-listings" class="flex items-center gap-3 rounded-xl border border-slate-700 bg-slate-800 px-4 py-4 hover:bg-slate-700/70 transition-colors">
                <img src="/img/misc/bag.png" class="h-7 w-7 shrink-0 object-contain" alt="">
                <div class="min-w-0">
                    <p class="font-semibold text-slate-100 flex items-center gap-2">Ваши лоты
                        <span class="rounded-full bg-amber-500/20 border border-amber-600/50 px-2 py-0.5 text-[11px] font-bold leading-none text-amber-300"><?= (int) $activeListings ?></span>
                    </p>
                    <p class="text-xs text-slate-400">Управляйте активными лотами</p>
                </div>
            </a>
            <a href="/market/history" class="flex items-center gap-3 rounded-xl border border-slate-700 bg-slate-800 px-4 py-4 hover:bg-slate-700/70 transition-colors">
                <img src="/img/misc/coin.png" class="h-7 w-7 shrink-0 object-contain" alt="">
                <div class="min-w-0">
                    <p class="font-semibold text-slate-100 flex items-center gap-2">История сделок
                        <span class="rounded-full bg-emerald-500/20 border border-emerald-600/50 px-2 py-0.5 text-[11px] font-bold leading-none text-emerald-300"><?= (int) $soldCount ?></span>
                    </p>
                    <p class="text-xs text-slate-400">Ваши покупки и продажи</p>
                </div>
            </a>
        </div>
    </div>

    <!-- Категории -->
    <div>
        <p class="text-sm text-slate-400 mb-2">Категории рынка</p>
        <div class="overflow-hidden rounded-xl border border-slate-700 bg-slate-900/70 divide-y divide-slate-700/70">
            <?php foreach ($categories as $cat): ?>
                <a href="/market/listings?category=<?= esc($cat['slug']) ?>"
                    class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-slate-800 transition-colors">
                    <img src="<?= esc($catIcon[$cat['slug']] ?? '/img/misc/bag.png') ?>" class="h-6 w-6 shrink-0 object-contain" alt="">
                    <span class="font-semibold text-slate-100"><?= esc($cat['label']) ?></span>
                    <span class="ml-auto text-xs text-slate-500"><?= (int) $cat['count'] ?> лотов</span>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-slate-600"><path d="M9 18l6-6-6-6"/></svg>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
