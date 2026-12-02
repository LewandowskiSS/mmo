<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div x-data="marketHistory()" x-init="load()" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-400 mb-1"><a href="/" class="hover:text-white">Главная</a> / <a href="/town" class="hover:text-white">Город</a> / <a href="/market" class="hover:text-white">Рынок игроков</a></p>
            <h1 class="text-2xl font-bold flex items-center gap-2 whitespace-nowrap"><img src="/img/misc/coin.png" class="h-7 w-7 shrink-0 object-contain" alt=""> История сделок</h1>
        </div>
        <a href="/market" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="shrink-0"><path d="M15 18l-6-6 6-6"/></svg> К рынку
        </a>
    </div>

    <div class="rounded-xl border border-slate-800 bg-slate-900/50 divide-y divide-slate-800">
        <template x-for="d in deals" :key="d.id">
            <div class="flex items-center gap-3 px-4 py-3 text-sm">
                <span class="shrink-0 text-lg font-bold" :class="d.direction === 'buy' ? 'text-emerald-400' : 'text-red-400'" x-text="d.direction === 'buy' ? '→' : '←'"></span>
                <template x-if="d.icon"><img :src="d.icon" class="w-7 h-7 object-contain shrink-0" alt=""></template>
                <template x-if="!d.icon"><span class="text-xl shrink-0" x-text="d.emoji"></span></template>
                <div class="min-w-0 flex-1">
                    <p class="truncate">
                        <a :href="'/item/inspect/' + d.item_id" :class="d.rarity_class" class="font-semibold hover:underline" x-text="d.name"></a>
                        <span class="text-slate-400"> за</span>
                        <img src="/img/misc/coin.png" class="inline w-3.5 h-3.5 align-middle object-contain" alt="">
                        <span class="text-amber-300 font-semibold" x-text="fmt(d.total_price)"></span>
                        <span class="text-slate-400" x-text="d.direction === 'buy' ? ' от ' : ' кому '"></span>
                        <span class="text-slate-200" x-text="d.counterparty.name"></span>
                    </p>
                    <p class="text-[11px] text-slate-500" x-text="d.sold_ago + (d.quantity > 1 ? (' · ×' + d.quantity) : '')"></p>
                </div>
            </div>
        </template>
        <p x-show="!deals.length && !busy" x-cloak class="py-10 text-center text-slate-500">Сделок пока нет. Купите или продайте предмет на рынке.</p>
    </div>

    <div x-show="totalPages > 1" x-cloak class="flex flex-wrap items-center justify-center gap-2">
        <button type="button" @click="goPage(page - 1)" :disabled="page <= 1 || busy" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">← Назад</button>
        <span class="text-sm text-slate-400"><span x-text="page"></span> / <span x-text="totalPages"></span></span>
        <button type="button" @click="goPage(page + 1)" :disabled="page >= totalPages || busy" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">Вперёд →</button>
    </div>
</div>

<script>
function marketHistory() {
    return {
        deals: [], page: 1, totalPages: 1, busy: false,
        fmt(n) { return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0)); },
        async load() {
            this.busy = true;
            try {
                const params = new URLSearchParams(window.location.search);
                params.set('page', String(this.page));
                const data = await Game.get('/market/historyData?' + params.toString());
                if (data && data.success) {
                    this.deals = data.deals || [];
                    this.page = data.page || 1;
                    this.totalPages = data.total_pages || 1;
                }
            } finally { this.busy = false; }
        },
        async goPage(p) {
            const target = Math.max(1, Math.min(this.totalPages, p));
            if (this.busy || target === this.page) return;
            this.page = target;
            const url = new URL(window.location.href);
            url.searchParams.set('page', String(this.page));
            window.history.replaceState({}, '', url.toString());
            await this.load();
        },
    };
}
</script>

<?= $this->endSection() ?>
