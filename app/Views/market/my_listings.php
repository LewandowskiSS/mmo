<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div x-data="marketMyListings({ maxListings: <?= (int) $maxListings ?> })" x-init="load()" class="market-wide w-full max-w-7xl mx-auto space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 w-full">
        <div>
            <p class="text-sm text-slate-400 mb-1"><a href="/" class="hover:text-white">Главная</a> / <a href="/town" class="hover:text-white">Город</a> / <a href="/market" class="hover:text-white">Рынок игроков</a></p>
            <h1 class="text-2xl font-bold flex items-center gap-2 whitespace-nowrap"><img src="/img/misc/bag.png" class="h-7 w-7 shrink-0 object-contain" alt=""> Мои лоты</h1>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" @click="toggleMulti()" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0"><polyline points="9 11 12 14 22 4"></polyline><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                <span x-text="multiMode ? 'Отключить мультивыбор' : 'Включить мультивыбор'"></span>
            </button>
            <a href="/market" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0"><path d="M15 18l-6-6 6-6"/></svg> К рынку
            </a>
        </div>
    </div>

    <div x-show="multiMode" x-cloak class="flex w-full flex-wrap items-center gap-2 rounded-lg border border-red-800/50 bg-red-950/30 px-4 py-2.5 text-sm">
        <span class="text-slate-300">Выбрано: <b x-text="selected.length"></b></span>
        <button type="button" @click="selectAll()" class="rounded-md bg-slate-700 hover:bg-slate-600 px-3 py-1 text-xs font-semibold text-white">Выбрать все</button>
        <button type="button" @click="cancelSelected()" :disabled="selected.length === 0" class="rounded-md bg-red-600 hover:bg-red-500 px-3 py-1 text-xs font-semibold text-white disabled:opacity-50">Снять выбранные</button>
    </div>

    <div class="grid w-full gap-5 lg:grid-cols-[280px_minmax(0,1fr)]">
        <aside class="min-w-0">
            <?= $this->include('market/_filters', ['categories' => $categories, 'rarityNames' => $rarityNames, 'filters' => $filters, 'scope' => 'my']) ?>
        </aside>

        <section class="min-w-0 space-y-3">
            <div class="flex items-center justify-between text-sm text-slate-400">
                <span>Активных лотов: <b class="text-slate-200" x-text="activeCount"></b> / <?= (int) $maxListings ?></span>
                <span class="text-xs">Показано: <span x-text="totalItems"></span></span>
            </div>

            <?= $this->include('market/_my_listings_table') ?>
        </section>
    </div>
</div>

<?= $this->include('market/_my_listings_script') ?>

<?= $this->endSection() ?>
