<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<script>
window.__MARKET_SEED__ = <?= json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
</script>

<div x-data="marketListings(window.__MARKET_SEED__ || {})" class="market-wide w-full max-w-7xl mx-auto space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 w-full">
        <div>
            <p class="text-sm text-slate-400 mb-1"><a href="/" class="hover:text-white">Главная</a> / <a href="/town" class="hover:text-white">Город</a> / <a href="/market" class="hover:text-white">Рынок игроков</a></p>
            <h1 class="text-2xl font-bold flex items-center gap-2 whitespace-nowrap"><img src="/img/misc/shop.png" class="h-7 w-7 shrink-0 object-contain" alt=""> Витрина лотов</h1>
        </div>
        <div class="flex items-center gap-2">
            <a href="/market/my-listings" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
                <img src="/img/misc/bag.png" class="h-4 w-4 shrink-0 object-contain" alt=""> Мои лоты
            </a>
            <a href="/market" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0"><path d="M15 18l-6-6 6-6"/></svg> Назад
            </a>
        </div>
    </div>

    <div class="grid w-full gap-5 lg:grid-cols-[280px_minmax(0,1fr)]">
        <aside class="min-w-0">
            <?= $this->include('market/_filters', ['categories' => $categories, 'rarityNames' => $rarityNames, 'filters' => $filters, 'scope' => 'listings']) ?>
        </aside>

        <section class="min-w-0 space-y-3">
            <div class="flex items-center justify-between text-sm text-slate-400">
                <span>Найдено лотов: <b class="text-slate-200" x-text="totalItems"></b></span>
                <span class="text-xs">Ваш кошелёк: <img src="/img/misc/coin.png" class="inline w-3.5 h-3.5 align-middle object-contain" alt=""> <b class="text-amber-300" x-text="fmt(wallet)"></b></span>
            </div>

            <?= $this->include('market/_listings_table') ?>
        </section>
    </div>

    <?= $this->include('market/_buy_modal') ?>
</div>

<?= $this->include('market/_listings_script') ?>

<?= $this->endSection() ?>
