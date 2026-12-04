<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div class="space-y-5" x-data="emeraldStore(<?= (int) $diamonds ?>)">
    <!-- Верхний баннер с балансом изумрудов -->
    <div class="rounded-2xl border border-emerald-700/40 bg-gradient-to-r from-emerald-900/40 to-neutral-900 p-5 flex items-center justify-between gap-4">
        <div class="min-w-0">
            <h1 class="text-xl font-bold text-white flex items-center gap-2">
                <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-6 h-6 object-contain" style="image-rendering: pixelated;" alt="">
                Изумрудный магазин
            </h1>
            <p class="text-sm text-neutral-400 mt-1">Покупайте улучшения и косметику за изумруды.</p>
        </div>
        <div class="shrink-0 inline-flex items-center gap-2 rounded-xl border border-emerald-700/50 bg-neutral-950/60 px-4 py-2">
            <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-5 h-5 object-contain" style="image-rendering: pixelated;" alt="">
            <span class="text-lg font-bold text-emerald-300" x-text="fmt(diamonds)" title="<?= (int) $diamonds ?>"><?= (int) $diamonds ?></span>
        </div>
    </div>

    <!-- Витрина товаров -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <?php foreach ($products as $id => $p): ?>
            <div class="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-4 flex flex-col gap-3">
                <div class="flex items-center gap-3">
                    <span class="w-12 h-12 shrink-0 rounded-xl bg-neutral-950/70 border border-neutral-800 flex items-center justify-center overflow-hidden">
                        <img src="<?= esc(game_icon_src($p['icon']), 'attr') ?>" class="w-9 h-9 object-contain" style="image-rendering: pixelated;" alt="">
                    </span>
                    <div class="min-w-0">
                        <p class="font-semibold text-neutral-100 leading-tight"><?= esc($p['name']) ?></p>
                        <p class="text-xs text-neutral-400 mt-0.5"><?= esc($p['description']) ?></p>
                    </div>
                </div>
                <div class="mt-auto flex items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 text-emerald-300 font-bold">
                        <?php if (! empty($p['price_from'])): ?><span class="text-neutral-400 text-sm font-normal">от</span><?php endif; ?>
                        <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-4 h-4 object-contain" style="image-rendering: pixelated;" alt="">
                        <span><?= (int) $p['price'] ?></span>
                    </span>
                    <?php if (($p['kind'] ?? '') === 'link'): ?>
                        <button type="button" @click="openInfo(<?= esc(json_encode(['id' => $id] + $p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), 'attr') ?>)"
                            class="px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold transition-colors">Подробнее</button>
                    <?php else: ?>
                        <button type="button" @click="confirmBuy(<?= esc(json_encode(['id' => $id] + $p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), 'attr') ?>)"
                            :disabled="busy"
                            class="px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold transition-colors disabled:opacity-50">Купить</button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Модалка: описание товара-ссылки (цвет никнейма) -->
    <div x-show="info" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/70" @click.self="info = null">
        <div class="w-full max-w-md rounded-2xl bg-[#141414] border border-neutral-800 shadow-2xl overflow-hidden" x-show="info" x-transition>
            <div class="flex items-start justify-between gap-3 p-5 border-b border-neutral-800">
                <div class="flex items-center gap-3">
                    <span class="w-12 h-12 shrink-0 rounded-xl bg-neutral-950/70 border border-neutral-800 flex items-center justify-center">
                        <img :src="info ? assetUrl(info.icon) : ''" class="w-9 h-9 object-contain" style="image-rendering: pixelated;" alt="">
                    </span>
                    <div>
                        <p class="font-semibold text-neutral-100" x-text="info ? info.name : ''"></p>
                        <p class="text-xs text-neutral-400 mt-0.5" x-text="info ? info.description : ''"></p>
                    </div>
                </div>
                <button type="button" @click="info = null" class="text-neutral-400 hover:text-white text-xl leading-none">×</button>
            </div>
            <div class="p-5">
                <p class="text-sm text-neutral-300">Создайте уникальный цвет ника: сплошной, градиент, анимированный градиент или фирменную анимацию редкости.</p>
                <a href="/user/character/username-colour" class="mt-4 inline-flex w-full items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold transition-colors">Перейти в конструктор</a>
            </div>
        </div>
    </div>

    <!-- Модалка: подтверждение покупки -->
    <div x-show="buyItem" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/70" @click.self="buyItem = null">
        <div class="w-full max-w-md rounded-2xl bg-[#141414] border border-neutral-800 shadow-2xl overflow-hidden" x-show="buyItem" x-transition>
            <div class="p-5 border-b border-neutral-800">
                <p class="font-semibold text-neutral-100" x-text="buyItem ? ('Купить: ' + buyItem.name) : ''"></p>
            </div>
            <div class="p-5 space-y-3">
                <p class="text-sm text-neutral-300" x-text="buyItem ? buyItem.description : ''"></p>
                <div class="flex items-center justify-between rounded-lg bg-neutral-950/60 border border-neutral-800 px-4 py-2.5">
                    <span class="text-sm text-neutral-400">Цена</span>
                    <span class="inline-flex items-center gap-1.5 text-emerald-300 font-bold">
                        <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-4 h-4 object-contain" style="image-rendering: pixelated;" alt="">
                        <span x-text="buyItem ? buyItem.price : 0"></span>
                    </span>
                </div>
                <div class="flex gap-2">
                    <button type="button" @click="buyItem = null" class="flex-1 px-4 py-2.5 rounded-lg border border-neutral-700 text-neutral-200 hover:bg-neutral-800 transition-colors">Отмена</button>
                    <button type="button" @click="doBuy()" :disabled="busy"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold transition-colors disabled:opacity-50">
                        Купить за <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-4 h-4 object-contain inline-block" style="image-rendering: pixelated;" alt=""><span x-text="buyItem ? buyItem.price : 0"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function emeraldStore(initialDiamonds) {
    return {
        diamonds: initialDiamonds || 0,
        busy: false,
        info: null,
        buyItem: null,

        fmt(n) {
            return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0));
        },

        assetUrl(p) {
            if (!p) return '';
            return String(p).startsWith('/') || /^https?:/.test(p) ? String(p) : '/' + String(p).replace(/^\/+/, '');
        },

        openInfo(p) {
            this.info = p;
        },

        confirmBuy(p) {
            this.buyItem = p;
        },

        async doBuy() {
            if (this.busy || !this.buyItem) return;
            if (this.diamonds < this.buyItem.price) {
                Game.toast('Недостаточно изумрудов', 'error');
                return;
            }
            this.busy = true;
            try {
                const data = await Game.post('/emerald-store/buy', { product: this.buyItem.id }, 0);
                Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                if (data.success) {
                    if (data.diamonds !== undefined) {
                        this.diamonds = data.diamonds;
                        const root = document.querySelector('[x-data^="layout("]');
                        if (root && window.Alpine) {
                            const comp = Alpine.$data(root);
                            if (comp && comp.st) comp.st.diamonds = data.diamonds;
                        }
                    }
                    if (data.state) Game.updateState(data.state);
                    this.buyItem = null;
                }
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>

<?= $this->endSection() ?>