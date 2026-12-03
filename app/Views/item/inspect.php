<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-400 mb-1"><a href="/" class="hover:text-white">Главная</a> / <a href="/market" class="hover:text-white">Рынок</a> / Инспекция предмета</p>
            <h1 class="text-2xl font-bold flex items-center gap-2"><img src="/img/misc/bag.png" class="h-7 w-7 shrink-0 object-contain" alt=""> Инспекция предмета</h1>
        </div>
        <a href="/market/listings" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0"><path d="M15 18l-6-6 6-6"/></svg> К рынку
        </a>
    </div>

    <div class="rounded-2xl border border-neutral-700 bg-[#141414] p-6">
        <div class="flex flex-wrap items-center gap-4">
            <?php if ($item['icon'] !== ''): ?>
                <img src="<?= esc($item['icon']) ?>" class="h-20 w-20 object-contain shrink-0" alt="">
            <?php endif; ?>
            <div class="min-w-0">
                <p class="text-2xl font-bold <?= esc($item['rarity_class']) ?>"><?= esc($item['name']) ?></p>
                <p class="mt-1 text-sm text-slate-400"><?= esc($item['description'] ?: 'Описание отсутствует.') ?></p>
            </div>
        </div>
        <div class="mt-5 grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                <p class="text-xs uppercase tracking-wider text-slate-500">Редкость</p>
                <p class="mt-1 font-semibold <?= esc($item['rarity_class']) ?>"><?= esc($item['rarity_name']) ?></p>
            </div>
            <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                <p class="text-xs uppercase tracking-wider text-slate-500">Цена NPC</p>
                <p class="mt-1 font-semibold text-amber-300"><img src="/img/misc/coin.png" class="inline w-4 h-4 align-middle object-contain" alt=""> <?= number_format((int) $item['npc_price'], 0, '.', ' ') ?></p>
            </div>
            <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                <p class="text-xs uppercase tracking-wider text-slate-500">Тип</p>
                <p class="mt-1 font-semibold text-slate-200"><?= esc($item['type_name']) ?></p>
            </div>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="rounded-xl border border-neutral-800 bg-[#141414] p-5">
            <h2 class="font-semibold text-slate-200 mb-3">Метрики</h2>
            <table class="w-full text-sm">
                <tbody>
                    <tr class="border-b border-neutral-800"><td class="py-2 text-slate-400">У вас в наличии</td><td class="py-2 text-right font-semibold text-slate-100"><?= (int) $own ?></td></tr>
                    <tr class="border-b border-neutral-800"><td class="py-2 text-slate-400">В коллекции</td><td class="py-2 text-right font-semibold <?= ! empty($in_collection) ? 'text-emerald-400' : 'text-slate-400' ?>"><?= ! empty($in_collection) ? 'Да' : 'Нет' ?> <a href="/collections?tab=items" class="text-xs font-medium text-slate-500 hover:text-white">→ Коллекции</a></td></tr>
                    <tr class="border-b border-neutral-800"><td class="py-2 text-slate-400">Всего в игре (Circulation)</td><td class="py-2 text-right font-semibold text-slate-100"><?= number_format((int) $circulation, 0, '.', ' ') ?></td></tr>
                    <tr class="border-b border-neutral-800"><td class="py-2 text-slate-400">Всего продано на рынке</td><td class="py-2 text-right font-semibold text-slate-100"><?= number_format((int) $sold_total, 0, '.', ' ') ?> <span class="text-xs text-slate-500">(<?= (int) $deal_count ?> сделок)</span></td></tr>
                    <tr><td class="py-2 text-slate-400">Дата добавления в игру</td><td class="py-2 text-right font-semibold text-slate-100"><?= $item['created_at'] ? esc(date('d.m.Y', strtotime($item['created_at']))) : '—' ?></td></tr>
                </tbody>
            </table>
        </div>

        <div class="rounded-xl border border-amber-800/50 bg-gradient-to-b from-neutral-900 to-[#141414] p-5">
            <h2 class="font-semibold text-slate-200 mb-3">Текущая рыночная цена</h2>
            <?php if ((int) $market_count > 0): ?>
                <p class="text-2xl font-bold text-amber-300">
                    от <?= number_format((int) $market_min, 0, '.', ' ') ?> до <?= number_format((int) $market_max, 0, '.', ' ') ?>
                    <img src="/img/misc/coin.png" class="inline w-5 h-5 align-middle object-contain" alt="">
                </p>
                <p class="mt-1 text-xs text-slate-500">Активных лотов: <?= (int) $market_count ?></p>
            <?php else: ?>
                <p class="text-lg text-slate-400">Нет лотов</p>
            <?php endif; ?>
            <p class="mt-3 text-sm text-slate-400">Средняя цена продажи: <b class="text-slate-200"><?= $avg_price > 0 ? number_format($avg_price, 0, '.', ' ') : '—' ?></b></p>
            <a href="/market/listings?item_id=<?= (int) $item['id'] ?>" class="mt-4 inline-block rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] px-4 py-2 text-sm font-semibold text-neutral-900">Смотреть на рынке</a>
        </div>
    </div>

    <!-- График -->
    <?= $this->include('item/_chart') ?>
</div>

<?= $this->endSection() ?>
