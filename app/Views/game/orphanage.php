<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<?php
// Денежный формат сервера — те же правила, что Game.fmt() в public/js/game.js.
$fmt = static function (int $n): string {
    if ($n <= 999999) {
        return (string) $n;
    }
    if ($n <= 999999999) {
        return (string) (floor(($n / 1e6) * 100) / 100) . 'млн';
    }

    return (string) (floor(($n / 1e9) * 1000) / 1000) . 'млрд';
};
$resetIn = (int) ($status['reset_in'] ?? 0);
?>
<div class="space-y-5" x-data="orphanagePage(<?= htmlspecialchars(json_encode($status, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>)">
    <!-- Верхняя карточка: иконка, заголовок и описание -->
    <div class="rounded-2xl border border-amber-700/40 bg-gradient-to-r from-amber-900/35 via-neutral-900 to-neutral-900 p-5 flex items-center gap-4">
        <span class="w-16 h-16 shrink-0 rounded-xl bg-neutral-950/70 border border-neutral-800 flex items-center justify-center overflow-hidden">
            <img src="<?= base_url('img/misc/orphanage.png') ?>" class="w-14 h-14 object-contain" style="image-rendering: pixelated;" alt="Приют">
        </span>
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-white">Приют</h1>
            <p class="text-sm text-neutral-400 mt-1">Помогайте тем, кому повезло меньше. Пожертвования наполняют общий суточный фонд: закрытые уровни дают всем жертвователям бонусы к опыту, золоту и шансу редкости в Путешествии.</p>
        </div>
    </div>

    <!-- Информационная плашка о суточном сбросе -->
    <div class="rounded-xl border border-sky-700/40 bg-sky-950/30 px-4 py-3 flex items-start sm:items-center gap-3 flex-wrap">
        <svg class="w-5 h-5 shrink-0 text-sky-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        <p class="text-sm text-sky-100/90 min-w-0 flex-1">
            Баффы Приюта действуют только сегодня: фонд и личный вклад обнуляются в <b>00:00</b> по времени сервера.
        </p>
        <span class="shrink-0 inline-flex items-center gap-2 rounded-lg border border-sky-700/50 bg-neutral-950/60 px-3 py-1.5">
            <span class="text-[11px] uppercase tracking-wider text-sky-300/80">до сброса</span>
            <span class="text-sm font-bold text-sky-200 tabular-nums" x-text="countdown"><?= esc(gmdate('H:i:s', $resetIn)) ?></span>
        </span>
    </div>

    <div class="grid w-full gap-5 lg:grid-cols-2 items-start">
        <!-- Левая колонка: личный бафф и свои пожертвования -->
        <div class="space-y-5 min-w-0">
            <div class="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-5">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <div class="flex items-center gap-2">
                        <h2 class="text-base font-bold text-white">Личный дневной бафф</h2>
                        <span x-data="{ open: false }" class="relative inline-flex items-center group" @click="open = !open" @click.outside="open = false">
                            <span class="w-4 h-4 rounded-full bg-neutral-800 border border-neutral-700 text-neutral-300 text-[10px] font-semibold inline-flex items-center justify-center cursor-help select-none">?</span>
                            <span class="pointer-events-none opacity-0 group-hover:opacity-100 transition-opacity duration-150 absolute left-full ml-2.5 top-0 z-50 w-72 px-3.5 py-3 rounded-xl bg-neutral-950 border border-neutral-700 shadow-2xl text-xs text-neutral-300 leading-relaxed text-left whitespace-normal"
                                  :class="open ? 'opacity-100' : ''">
                                <span class="absolute right-full top-3 border-4 border-transparent border-r-neutral-950"></span>
                                При достижении дневного порога (<b class="text-amber-300" x-text="fmt(status.daily_min)"></b> золота эквивалента) активируются глобальные баффы закрытых уровней Приюта на текущие сутки + персональный бонус <b class="text-emerald-300">+<span x-text="status.personal_bonus || 5"></span>% опыта</b> на 1 час (раз в день).
                            </span>
                        </span>
                    </div>
                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full"
                          :class="status.is_active ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/40' : 'bg-neutral-800 text-neutral-400 border border-neutral-700'"
                          x-text="status.is_active ? ('Активен · Уровень ' + status.active_tier) : 'Не активен'"></span>
                </div>

                <div class="mt-4 flex items-center justify-between text-xs text-neutral-400">
                    <span>Внесено сегодня</span>
                    <span class="tabular-nums">
                        <b class="text-neutral-100" x-text="fmt(status.personal_today)"></b>
                        / <span x-text="fmt(status.daily_min)"></span>
                        <img src="<?= base_url('img/misc/coin.png') ?>" class="inline-block w-3.5 h-3.5 object-contain align-text-bottom" alt="">
                    </span>
                </div>
                <div class="mt-1.5 h-2 rounded-full bg-neutral-800 overflow-hidden">
                    <div class="h-full bg-amber-400 transition-all duration-300" :style="'width:' + status.personal_percent + '%'"></div>
                </div>
                <p class="mt-2 text-[11px] text-neutral-500" x-text="personalHint()"></p>

                <button type="button" @click="openDonate()"
                        class="mt-4 w-full px-4 py-2.5 rounded-xl bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold text-sm transition-colors">
                    Пожертвовать
                </button>
                <p class="mt-2 text-[11px] text-neutral-500">
                    Доступно: <img src="<?= base_url('img/misc/coin.png') ?>" class="inline-block w-3 h-3 object-contain align-text-bottom" alt=""> <span class="text-neutral-300 tabular-nums" x-text="fmt(status.gold_balance)"></span>
                    · в банке <span class="text-neutral-300 tabular-nums" x-text="fmt(status.bank_balance)"></span>
                    · <img src="<?= base_url('img/misc/emerald.png') ?>" class="inline-block w-3 h-3 object-contain align-text-bottom" alt=""> <span class="text-neutral-300 tabular-nums" x-text="fmt(status.diamond_balance)"></span>
                </p>
            </div>

            <div class="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-5">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <h2 class="text-base font-bold text-white">Ваши пожертвования</h2>
                    <button type="button" @click="historyOpen = true"
                            class="text-xs px-2.5 py-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 text-neutral-300 hover:bg-neutral-700 hover:text-white transition-colors">
                        История пожертвований
                    </button>
                </div>

                <div class="mt-4 space-y-2">
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-neutral-800 bg-neutral-950/50 px-3 py-2.5">
                        <span class="flex items-center gap-2 text-sm text-neutral-300">
                            <img src="<?= base_url('img/misc/coin.png') ?>" class="w-5 h-5 object-contain" alt="">
                            Золото
                        </span>
                        <span class="text-lg font-bold text-amber-300 tabular-nums" x-text="fmt(myGold)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2 rounded-xl border border-neutral-800 bg-neutral-950/50 px-3 py-2.5">
                        <span class="flex items-center gap-2 text-sm text-neutral-300">
                            <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-5 h-5 object-contain" alt="">
                            Изумруды
                        </span>
                        <span class="text-lg font-bold text-emerald-300 tabular-nums" x-text="fmt(myDiamonds)"></span>
                    </div>
                </div>
                <p class="text-[11px] text-neutral-500 mt-2">Внесено вами за всё время (1 изумруд = <span x-text="fmt(status.diamond_rate || 5000)"></span> золота фонда).</p>

                <template x-if="status.recent && status.recent.length">
                    <div class="mt-4 pt-3 border-t border-neutral-800 space-y-1.5">
                        <p class="text-[11px] uppercase tracking-wider text-neutral-500">Последние пожертвования</p>
                        <template x-for="(r, i) in status.recent" :key="i">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="truncate text-neutral-300" x-text="r.name"></span>
                                <span class="shrink-0 tabular-nums" :class="r.currency === 'diamonds' ? 'text-emerald-300' : 'text-amber-300'"
                                      x-text="r.currency === 'diamonds' ? ('+' + fmt(r.diamonds) + ' ◆') : ('+' + fmt(r.amount))"></span>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>

        <!-- Правая колонка: уровни (тиры 1–3) -->
        <div class="min-w-0">
            <div class="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-5">
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <h2 class="text-base font-bold text-white">Уровни</h2>
                    <span class="text-xs text-neutral-400">Фонд сегодня: <b class="text-amber-300 tabular-nums" x-text="fmt(status.total_gold)"></b></span>
                </div>

                <ol class="mt-4 relative space-y-4">
                    <template x-for="t in status.tiers" :key="t.tier">
                        <li class="relative pl-9">
                            <span class="absolute left-0 top-0 w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold border"
                                  :class="t.reached ? 'bg-emerald-500 border-emerald-400 text-neutral-900' : 'bg-neutral-900 border-neutral-700 text-neutral-400'"
                                  x-text="t.tier"></span>
                            <div class="rounded-xl border p-3"
                                 :class="t.reached ? 'border-emerald-700/50 bg-emerald-950/20' : 'border-neutral-800 bg-neutral-950/50'">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="text-sm font-semibold text-neutral-100" x-text="'Уровень ' + t.tier"></span>
                                    <span class="text-xs tabular-nums"
                                          :class="t.reached ? 'text-emerald-300' : 'text-neutral-400'"
                                          x-text="t.reached ? ('Закрыт · ' + t.percent + '%') : (t.percent + '% · цель ' + fmt(t.goal))"></span>
                                </div>
                                <div class="mt-2 h-2 rounded-full bg-neutral-800 overflow-hidden">
                                    <div class="h-full transition-all duration-300"
                                         :class="t.reached ? 'bg-emerald-500' : 'bg-amber-400'"
                                         :style="'width:' + t.percent + '%'"></div>
                                </div>
                                <p class="mt-2 text-[11px] text-neutral-500" x-show="!t.reached"
                                   x-text="'Осталось ' + fmt(t.remaining) + ' золота до закрытия'"></p>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    <template x-for="(b, i) in t.bonus_text" :key="i">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                              :class="['bg-purple-500/10 border-purple-400/30 text-purple-300', 'bg-amber-500/10 border-amber-400/30 text-amber-300', 'bg-sky-500/10 border-sky-400/30 text-sky-300'][i]"
                                              x-text="b"></span>
                                    </template>
                                </div>
                            </div>
                        </li>
                    </template>
                </ol>

                <p class="mt-4 text-[11px] text-neutral-500">
                    Бонус получает каждый, кто лично внёс минимум <span class="text-neutral-300" x-text="fmt(status.daily_min)"></span> золота (эквивалента) за сутки. Чем выше закрытый уровень фонда, тем сильнее бафф.
                </p>
            </div>
        </div>
    </div>

    <!-- Модалка «Пожертвовать в Приют» -->
    <div x-show="donateOpen" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/70" @click.self="donateOpen = false" @keydown.escape.window="donateOpen = false">
        <div class="w-full max-w-lg rounded-2xl border border-neutral-800 bg-[#141414] shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-neutral-800">
                <h3 class="text-base font-bold text-white">Пожертвовать в Приют</h3>
                <button type="button" @click="donateOpen = false" class="w-8 h-8 rounded-lg text-neutral-400 hover:text-white hover:bg-neutral-800 transition-colors text-xl leading-none">×</button>
            </div>

            <div class="p-5 space-y-4">
                <div>
                    <label class="block text-xs text-neutral-400 mb-1.5">Валюта / источник</label>
                    <div class="space-y-2">
                        <template x-for="src in sources" :key="src.key">
                            <button type="button" @click="pickSource(src.key)"
                                    class="w-full flex items-center justify-between gap-3 px-3 py-2.5 rounded-xl border text-left transition-colors"
                                    :class="source === src.key ? 'border-[#f8b896]/70 bg-[#f8b896]/10' : 'border-neutral-800 bg-neutral-950/50 hover:bg-neutral-900'">
                                <span class="flex items-center gap-2 text-sm text-neutral-200">
                                    <img :src="sourceIcon(src.key)" class="w-5 h-5 object-contain" alt="">
                                    <span x-text="src.label"></span>
                                </span>
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full"
                                      :class="src.fee > 0 ? 'bg-amber-500/10 text-amber-300 border border-amber-500/30' : 'bg-emerald-500/10 text-emerald-300 border border-emerald-500/30'"
                                      x-text="src.fee > 0 ? ('Комиссия ' + src.fee + '%') : 'Без комиссии'"></span>
                            </button>
                        </template>
                    </div>
                    <p class="mt-1.5 text-[11px] text-neutral-500" x-text="balanceHint()"></p>
                </div>

                <div>
                    <label class="block text-xs text-neutral-400 mb-1.5">Сумма</label>
                    <div class="flex items-center rounded-xl border border-neutral-700 bg-neutral-950/70 px-3">
                        <img :src="sourceIcon(source)" class="w-4 h-4 object-contain shrink-0" alt="">
                        <input type="text" inputmode="numeric" x-model="amount" @keydown.enter.prevent="donate()"
                               class="w-full bg-transparent px-2 py-2.5 text-sm text-neutral-100 focus:outline-none tabular-nums"
                               :placeholder="String(minAmount())">
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="q in quickAmounts" :key="q">
                            <button type="button" @click="amount = String(q)"
                                    class="px-2.5 py-1 rounded-lg border border-neutral-700 bg-neutral-800/80 text-xs text-neutral-300 hover:bg-neutral-700 hover:text-white transition-colors"
                                    x-text="'+' + fmt(q)"></button>
                        </template>
                    </div>
                </div>

                <div class="rounded-xl border border-neutral-800 bg-neutral-950/60 px-3 py-2.5 flex items-center justify-between gap-2">
                    <span class="text-xs text-neutral-400">Итоговая стоимость</span>
                    <span class="flex items-center gap-1.5 text-sm font-bold tabular-nums" :class="source === 'diamonds' ? 'text-emerald-300' : 'text-amber-300'">
                        <span x-text="fmt(totalCost())"></span>
                        <img :src="sourceIcon(source)" class="w-4 h-4 object-contain" alt="">
                    </span>
                </div>
                <p class="text-[11px] text-neutral-500" x-text="feeHint()"></p>
            </div>

            <div class="flex items-center justify-end gap-2 px-5 py-4 border-t border-neutral-800">
                <button type="button" @click="donateOpen = false"
                        class="px-4 py-2 rounded-lg border border-neutral-700 bg-neutral-800/80 text-sm text-neutral-300 hover:bg-neutral-700 hover:text-white transition-colors">
                    Отмена
                </button>
                <button type="button" @click="donate()" :disabled="busy"
                        class="px-5 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                    <span x-show="!busy">Отправить</span>
                    <span x-show="busy" x-cloak>Отправляем…</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Модалка «История пожертвований» -->
    <div x-show="historyOpen" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/70" @click.self="historyOpen = false" @keydown.escape.window="historyOpen = false">
        <div class="w-full max-w-md rounded-2xl border border-neutral-800 bg-[#141414] shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-neutral-800">
                <h3 class="text-base font-bold text-white">История пожертвований</h3>
                <button type="button" @click="historyOpen = false" class="w-8 h-8 rounded-lg text-neutral-400 hover:text-white hover:bg-neutral-800 transition-colors text-xl leading-none">×</button>
            </div>
            <div class="p-4 max-h-[60vh] overflow-y-auto space-y-1.5">
                <template x-if="!historyItems().length">
                    <p class="text-sm text-neutral-500 text-center py-6">Пожертвований пока нет.</p>
                </template>
                <template x-for="(h, i) in historyItems()" :key="h.id || i">
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-neutral-800 bg-neutral-950/50 px-3 py-2">
                        <span class="flex items-center gap-2 text-xs text-neutral-300 min-w-0">
                            <img :src="sourceIcon(h.currency)" class="w-4 h-4 object-contain shrink-0" alt="">
                            <span class="truncate" x-text="currencyLabel(h.currency)"></span>
                            <span class="shrink-0 text-neutral-500" x-text="h.created_at"></span>
                        </span>
                        <span class="shrink-0 text-sm font-semibold tabular-nums" :class="h.currency === 'diamonds' ? 'text-emerald-300' : 'text-amber-300'"
                              x-text="h.currency === 'diamonds' ? ('+' + fmt(h.diamonds)) : ('+' + fmt(h.gold))"></span>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

<script>
function orphanagePage(initial) {
    const seed = initial || {};
    const ICONS = {
        gold: '<?= base_url('img/misc/coin.png') ?>',
        bank_gold: '<?= base_url('img/misc/coin.png') ?>',
        diamonds: '<?= base_url('img/misc/emerald.png') ?>',
    };
    return {
        status: Object.assign({}, seed),
        amount: String(Number(seed.daily_min) || 25000),
        busy: false,
        countdown: '--:--:--',
        source: 'gold',
        donateOpen: false,
        historyOpen: false,
        sources: Array.isArray(seed.sources) && seed.sources.length ? seed.sources : [
            { key: 'gold', label: 'Золото на руках', fee: 2.5 },
            { key: 'bank_gold', label: 'Золото в банке', fee: 5.0 },
            { key: 'diamonds', label: 'Изумруды', fee: 0.0 },
        ],
        _timer: null,
        _started: null,

        init() {
            this._started = Date.now();
            this.tick();
            this._timer = setInterval(() => this.tick(), 1000);
        },

        destroy() {
            if (this._timer) clearInterval(this._timer);
        },

        /** Обратный отсчёт до 00:00 по времени сервера. */
        tick() {
            const elapsed = Math.floor((Date.now() - (this._started || Date.now())) / 1000);
            const left = Math.max(0, (Number(this.status.reset_in) || 0) - elapsed);
            const h = String(Math.floor(left / 3600)).padStart(2, '0');
            const m = String(Math.floor((left % 3600) / 60)).padStart(2, '0');
            const s = String(left % 60).padStart(2, '0');
            this.countdown = h + ':' + m + ':' + s;
        },

        fmt(n) {
            const v = Math.floor(Number(n) || 0);
            if (v <= 999999) return String(v);
            if (window.Game && Game.fmt) return Game.fmt(v);
            if (v <= 999999999) return String(Math.floor(v / 1e4) / 100) + 'млн';
            return String(Math.floor(v / 1e6) / 1000) + 'млрд';
        },

        /** Итого золота/изумрудов, внесённых персонажем за всё время. */
        get myGold() {
            const t = this.status.totals || {};
            return Number(t.gold || this.status.total_all_time || 0);
        },

        get myDiamonds() {
            const t = this.status.totals || {};
            return Number(t.diamonds || 0);
        },

        /** Быстрые пресеты: золото (5k/25k/100k) или изумруды (1/5/10). */
        get quickAmounts() {
            return this.source === 'diamonds' ? [1, 5, 10] : [5000, 25000, 100000];
        },

        personalHint() {
            const s = this.status;
            if (s.is_active) return 'Бафф активен до конца суток.';
            if (Number(s.reached_tier) < 1) return 'Сначала общими усилиями нужно закрыть Уровень 1.';
            const left = Math.max(0, Number(s.daily_min) - Number(s.personal_today));
            return 'Внесите ещё ' + this.fmt(left) + ' золота, чтобы получить бафф.';
        },

        sourceIcon(key) {
            return ICONS[key] || ICONS.gold;
        },

        currencyLabel(key) {
            return key === 'diamonds' ? 'Изумруды' : (key === 'bank_gold' ? 'Банк' : 'Золото');
        },

        minAmount() {
            return this.source === 'diamonds' ? Number(this.status.min_diamond_donation || 1) : Number(this.status.min_donation || 100);
        },

        parsedAmount() {
            return parseInt(String(this.amount || '').replace(/\D+/g, ''), 10) || 0;
        },

        /** Баланс выбранного источника. */
        balanceOf(source) {
            if (source === 'bank_gold') return Number(this.status.bank_balance || 0);
            if (source === 'diamonds') return Number(this.status.diamond_balance || 0);
            return Number(this.status.gold_balance || 0);
        },

        /** Комиссия источника в процентах. */
        feePercent(source) {
            return source === 'bank_gold' ? 5 : (source === 'gold' ? 2.5 : 0);
        },

        /** Итоговая стоимость с комиссией (ceil) — то, что уйдёт с баланса. */
        totalCost() {
            const a = this.parsedAmount();
            if (this.source === 'diamonds') return a;
            return Math.ceil(a * (1 + this.feePercent(this.source) / 100));
        },

        balanceHint() {
            const bal = this.balanceOf(this.source);
            if (this.source === 'diamonds') return 'Доступно: ' + this.fmt(bal) + ' изумрудов · без комиссии';
            if (this.source === 'bank_gold') return 'На счёте: ' + this.fmt(bal) + ' золота · комиссия 5%';
            return 'На руках: ' + this.fmt(bal) + ' золота · комиссия 2.5%';
        },

        feeHint() {
            const a = this.parsedAmount();
            if (this.source === 'diamonds') {
                const rate = Number(this.status.diamond_rate || 5000);
                return 'В фонд Приюта зачислится ' + this.fmt(a * rate) + ' золота (1 изумруд = ' + this.fmt(rate) + ').';
            }
            const fee = this.totalCost() - a;
            return fee > 0
                ? ('Комиссия ' + this.fmt(fee) + ' золота · в фонд зачислится ' + this.fmt(a) + '.')
                : ('В фонд зачислится ' + this.fmt(a) + ' золота.');
        },

        openDonate() {
            this.amount = String(this.source === 'diamonds' ? 1 : (Number(this.status.daily_min) || 25000));
            this.donateOpen = true;
        },

        pickSource(key) {
            this.source = key;
            this.amount = String(key === 'diamonds' ? 1 : (Number(this.status.daily_min) || 25000));
        },

        historyItems() {
            return Array.isArray(this.status.history) ? this.status.history : [];
        },

        async donate() {
            if (this.busy) return;
            const amount = this.parsedAmount();
            if (amount < this.minAmount()) {
                Game.toast('Введите не меньше ' + this.fmt(this.minAmount()) + (this.source === 'diamonds' ? ' изумруда' : ' золота'), 'error');
                return;
            }
            if (this.totalCost() > this.balanceOf(this.source)) {
                Game.toast(this.source === 'bank_gold' ? 'Недостаточно золота на счёте' : (this.source === 'diamonds' ? 'Недостаточно изумрудов' : 'Недостаточно золота'), 'error');
                return;
            }
            this.busy = true;
            try {
                const data = await Game.post('/orphanage/donate', { amount: amount, currency: this.source }, 0);
                if (data.message) Game.toast(data.message, data.success ? 'success' : 'error');
                if (data.status) this.applyStatus(data.status);
                if (data.success && data.state && window.Game && Game.updateState) Game.updateState(data.state);
                if (data.success) this.donateOpen = false;
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.busy = false;
            }
        },

        applyStatus(next) {
            this.status = Object.assign({}, this.status, next);
            this._started = Date.now();
            this.tick();
        },
    };
}
</script>

<?= $this->endSection() ?>
