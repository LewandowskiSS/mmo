<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<script>window.__BANK_SEED__ = <?= json_encode($seed ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>

<div x-data="bankPage(window.__BANK_SEED__ || {})" x-init="load()" class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <p class="text-sm text-slate-400 mb-1">Центр города</p>
            <h1 class="text-2xl font-bold flex items-center gap-2 whitespace-nowrap"><?= game_icon('/img/misc/bank.png', 'h-8 w-8 align-middle inline-block mr-1 object-contain shrink-0') ?> Банк <span class="rounded-md border border-neutral-700 bg-neutral-800/80 px-2 py-0.5 text-[11px] font-semibold leading-none text-neutral-300 align-middle">+0%</span></h1>
        </div>
        <a href="/town" class="text-sm text-slate-400 hover:text-white flex items-center gap-1"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg> В город</a>
    </div>

    <div class="relative overflow-hidden rounded-2xl border border-amber-700/50 bg-gradient-to-br from-amber-900/70 via-slate-800 to-slate-900">
        <div class="absolute -right-8 -top-10 text-[9rem] opacity-10"><img src="/img/misc/bank.png" class="w-full h-full object-contain" alt=""></div>
        <div class="relative p-6 sm:p-8">
            <div class="relative flex items-center gap-3">
                <img src="/img/misc/bank.png" class="h-10 w-10 shrink-0 object-contain" alt="">
                <div>
                    <p class="text-sm uppercase tracking-widest text-amber-300">Надёжное хранилище</p>
                    <h2 class="mt-1 text-2xl font-bold">Твои деньги в безопасности</h2>
                </div>
            </div>
            <p class="relative mt-2 max-w-xl text-sm text-slate-300">Переводи золото между кошельком и банковским счётом. Введи сумму или используй быстрые кнопки.</p>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div class="rounded-xl border border-slate-700 bg-slate-800 p-5">
            <p class="text-sm text-slate-400">На руках</p>
            <p class="mt-2 text-3xl font-bold text-amber-300"><span x-text="format(gold)">0</span> <img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="золото"></p>
        </div>
        <div class="rounded-xl border border-emerald-700/50 bg-emerald-950/20 p-5">
            <p class="text-sm text-slate-400 flex items-center gap-2">На банковском счёте <span class="rounded-md border border-neutral-700 bg-neutral-800/80 px-1.5 py-0.5 text-[10px] font-semibold leading-none text-neutral-400">+0%</span></p>
            <p class="mt-2 text-3xl font-bold text-emerald-300"><span x-text="format(bank)">0</span> <img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="золото"></p>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-2">
        <form @submit.prevent="submit('/game/bank/deposit')" class="rounded-xl border border-slate-700 bg-slate-800 p-5">
            <h3 class="font-semibold">Положить золото</h3>
            <p class="mt-1 text-sm text-slate-400">Перевести золото с кошелька на счёт.</p>
            <input x-model.number="depositAmount" type="number" min="1" :max="gold" required class="mt-4 w-full rounded-lg border border-slate-600 bg-slate-900 px-3 py-2 text-white" placeholder="Сумма">
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" @click="depositAmount = gold" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500">Всё</button>
                <button type="button" @click="depositAmount = Math.floor(gold / 2)" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500">50%</button>
                <button type="submit" class="ml-auto rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold hover:bg-emerald-500">Положить</button>
            </div>
        </form>

        <form @submit.prevent="submit('/game/bank/withdraw')" class="rounded-xl border border-slate-700 bg-slate-800 p-5">
            <h3 class="font-semibold">Снять золото</h3>
            <p class="mt-1 text-sm text-slate-400">Перевести золото со счёта в кошелёк.</p>
            <input x-model.number="withdrawAmount" type="number" min="1" :max="bank" required class="mt-4 w-full rounded-lg border border-slate-600 bg-slate-900 px-3 py-2 text-white" placeholder="Сумма">
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" @click="withdrawAmount = bank" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500">Всё</button>
                <button type="button" @click="withdrawAmount = Math.floor(bank / 2)" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500">50%</button>
                <button type="submit" class="ml-auto rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold hover:bg-indigo-500">Снять</button>
            </div>
        </form>
    </div>

    <p x-show="message" class="flex items-center gap-1.5 rounded-lg bg-slate-800 px-4 py-3 text-sm text-slate-300">
        <img src="/img/misc/coin.png" class="h-4 w-4 shrink-0 object-contain" alt="Золото">
        <span x-text="message"></span>
    </p>

    <section class="rounded-xl border border-emerald-800/60 bg-gradient-to-b from-neutral-900 to-neutral-950 p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-semibold flex items-center gap-2">
                    <img src="/img/misc/coin.png" class="inline-block w-5 h-5 object-contain" alt="">
                    Инвестиционный вклад
                    <span class="rounded-md bg-emerald-500/15 border border-emerald-600/50 px-2 py-0.5 text-[11px] font-bold leading-none text-emerald-400">+5%</span>
                </h2>
                <p class="mt-1 text-sm text-slate-400">5% каждые 24 часа. Лимит вклада — 1 000 000 золота, излишек уходит на счёт (+0%).</p>
            </div>
            <div class="text-right">
                <p class="text-xs uppercase tracking-wider text-slate-500">На вкладе</p>
                <p class="mt-1 text-2xl font-bold text-emerald-300 whitespace-nowrap">
                    <span x-text="format(invested)">0</span>
                    <img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="">
                </p>
                <p class="mt-2 inline-flex items-center gap-1 rounded-md border border-emerald-700/40 bg-emerald-500/10 px-2 py-1 text-[11px] font-semibold leading-none text-emerald-300 whitespace-nowrap">
                    Всего заработано: +<span x-text="format(totalInterest)">0</span>
                    <img src="/img/misc/coin.png" class="inline-block w-3 h-3 align-middle object-contain" alt="">
                </p>
            </div>
        </div>

        <!-- Живой таймер следующей выплаты -->
        <div class="mt-4 rounded-lg border border-neutral-800 bg-[#141414] px-3 py-2.5 text-sm">
            <template x-if="invested > 0">
                <p class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-slate-300">
                    <span>Следующее начисление:</span>
                    <span class="inline-flex items-center gap-1 font-semibold text-emerald-400">+<span x-text="format(nextPayoutAmount)">0</span> <img src="/img/misc/coin.png" class="inline-block w-3.5 h-3.5 align-middle object-contain" alt=""></span>
                    <span class="text-slate-400">через</span>
                    <span class="rounded-md bg-neutral-800 px-1.5 py-0.5 font-mono text-xs tabular-nums text-emerald-300" x-text="countdownText">00:00:00</span>
                </p>
            </template>
            <template x-if="invested <= 0">
                <p class="text-slate-500">Начисления запустятся после первого вложения во вклад: +5% каждые 24 часа.</p>
            </template>
        </div>

        <div class="mt-4">
            <div class="flex items-center justify-between text-xs text-slate-400">
                <span><span x-text="format(invested)">0</span> / <span x-text="format(investMax)">1 000 000</span></span>
                <span x-text="limitPercent + '%'">0%</span>
            </div>
            <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-neutral-800">
                <div class="h-full rounded-full bg-gradient-to-r from-emerald-600 to-emerald-400 transition-all duration-500" :style="'width:' + limitPercent + '%'"></div>
            </div>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
            <div>
                <label class="text-xs text-slate-400">Сумма</label>
                <input x-model.number="investAmount" type="number" min="1" class="mt-1 w-full rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-white placeholder-neutral-600 focus:border-emerald-600 focus:outline-none" placeholder="Сумма золота">
                <div class="mt-2 flex flex-wrap gap-2">
                    <button type="button" @click="investAmount = Math.max(1, Math.floor(bank / 2))" class="rounded-md bg-neutral-700 px-3 py-1 text-xs hover:bg-neutral-600">50%</button>
                    <button type="button" @click="investAmount = investMaxAmount" class="rounded-md bg-neutral-700 px-3 py-1 text-xs hover:bg-neutral-600">Макс</button>
                    <button type="button" @click="fillToLimit()" :disabled="limitFillAmount <= 0" class="rounded-md bg-neutral-700 px-3 py-1 text-xs hover:bg-neutral-600 disabled:opacity-40 disabled:cursor-not-allowed">Добить до лимита</button>
                </div>
            </div>
            <div class="flex gap-2">
                <button type="button" @click="invest()" :disabled="busy" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold hover:bg-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed">Инвестировать</button>
                <button type="button" @click="investWithdraw()" :disabled="busy" class="rounded-lg bg-neutral-700 px-4 py-2 text-sm font-semibold hover:bg-neutral-600 disabled:opacity-50 disabled:cursor-not-allowed">Вывести</button>
            </div>
        </div>

        <!-- Авто-инвестирование добычи золота -->
        <div class="mt-5 rounded-lg border border-neutral-800 bg-[#141414] p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-slate-200 flex items-center gap-1.5">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-emerald-400"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                        Авто-инвестирование
                    </p>
                    <p class="mt-1 max-w-md text-xs leading-snug text-slate-500">Часть золота с боёв и квестов сразу уходит во вклад до заполнения лимита.</p>
                </div>
                <div class="inline-flex overflow-hidden rounded-lg border border-neutral-700 bg-neutral-900 p-0.5">
                    <template x-for="option in autoInvestOptions" :key="option">
                        <button type="button"
                                @click="setAutoInvest(option)"
                                :disabled="autoInvestBusy"
                                class="rounded-md px-3 py-1 text-xs font-semibold transition-colors disabled:opacity-50"
                                :class="autoInvestPercent === option ? 'bg-emerald-600 text-white' : 'text-neutral-400 hover:text-white'"
                                x-text="option === 0 ? 'Выкл' : option + '%'"></button>
                    </template>
                </div>
            </div>
        </div>

        <div class="mt-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-slate-300">Динамика вклада</h3>
                <div class="flex items-center gap-2">
                    <span class="hidden text-xs text-slate-500 sm:inline">Золото / Время</span>
                    <div class="inline-flex overflow-hidden rounded-lg border border-neutral-700 bg-[#141414] p-0.5">
                        <template x-for="option in chartPeriods" :key="option.value">
                            <button type="button"
                                    @click="setChartPeriod(option.value)"
                                    class="rounded-md px-2.5 py-1 text-[11px] font-semibold transition-colors"
                                    :class="chartPeriod === option.value ? 'bg-emerald-600 text-white' : 'text-neutral-400 hover:text-white'"
                                    x-text="option.label"></button>
                        </template>
                    </div>
                </div>
            </div>
            <div class="relative mt-3 h-52 rounded-lg border border-neutral-800 bg-[#141414] p-2">
                <canvas x-ref="chartCanvas" class="h-full w-full"></canvas>
                <div x-show="!chartPoints.length" class="absolute inset-0 flex items-center justify-center rounded-lg bg-[#141414] px-4 text-center text-sm text-slate-500">
                    Пока нет данных для графика. Сделайте первое вложение — статистика начнёт собираться.
                </div>
            </div>
        </div>
    </section>

    <section class="rounded-xl border border-slate-700 bg-slate-800 p-5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">История операций</h2>
                <p class="mt-1 text-sm text-slate-400">Последние операции по банковскому счёту.</p>
            </div>
            <span class="text-xs text-slate-500">5 на странице</span>
        </div>
        <div class="mt-4 divide-y divide-slate-700/70">
            <template x-for="transaction in transactions" :key="transaction.id">
                <div class="flex items-center justify-between gap-3 py-3 text-sm">
                    <div class="flex items-center gap-3">
                        <span class="text-lg" x-text="txIcon(transaction.type)"></span>
                        <div>
                            <p class="font-medium" x-text="txTitle(transaction.type)"></p>
                            <p class="text-xs text-slate-500"><span x-text="transaction.created_at"></span> · <span x-text="'....' + transaction.short_hash"></span></p>
                        </div>
                    </div>
                    <span class="font-semibold inline-flex items-center gap-1" :class="txTone(transaction.type)">
                        <span x-text="'....' + transaction.short_hash + ' ' + txSign(transaction.type) + format(transaction.amount)"></span>
                        <img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="">
                    </span>
                </div>
            </template>
            <p x-show="!transactions.length" class="py-6 text-center text-sm text-slate-500">Операций пока нет.</p>
        </div>
        <div x-show="totalPages > 1" class="mt-4 flex items-center justify-center gap-2">
            <button type="button" @click="loadTransactions(page - 1)" :disabled="page <= 1" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">                <svg class="inline w-3 h-3 align-middle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 6 12 12 18 18"></polyline></svg></button>
            <span class="text-sm text-slate-400"><span x-text="page"></span> / <span x-text="totalPages"></span></span>
            <button type="button" @click="loadTransactions(page + 1)" :disabled="page >= totalPages" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">                <svg class="inline w-3 h-3 align-middle" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 18 12 12 6 6"></polyline></svg></button>
        </div>
    </section>
</div>

<script>
function bankPage(seed = {}) {
    return {
        gold: 0, bank: 0, depositAmount: '', withdrawAmount: '', message: '', transactions: [], page: 1, totalPages: 1,
        invested: 0, investMax: 1000000, investAmount: '', busy: false,
        totalInterest: 0, autoInvestPercent: 0, autoInvestBusy: false,
        autoInvestOptions: [0, 5, 10, 20],
        nextPayoutTimestamp: null, nextPayoutAmount: 0, secondsLeft: 0, now: Date.now(),
        chartPeriods: [{value: '24h', label: '24ч'}, {value: '7d', label: '7д'}, {value: 'all', label: 'Всё'}],
        chartPeriod: 'all',
        chartPoints: [], chart: null,
        _ticker: null,
        get limitPercent() {
            if (!this.investMax) return 0;
            return Math.min(100, Math.round((this.invested / this.investMax) * 1000) / 10);
        },
        get investMaxAmount() {
            // «Макс» — доступно на основном счёте, но не более свободного лимита вклада.
            const free = Math.max(0, this.investMax - this.invested);
            return Math.max(0, Math.min(this.bank, free));
        },
        get limitFillAmount() {
            // «Добить до лимита» — ровно недостающая сумма, если её хватает на счёте.
            return this.investMaxAmount;
        },
        get countdownText() {
            const left = Math.max(0, this.secondsLeft - Math.floor((Date.now() - this.now) / 1000));
            const h = Math.floor(left / 3600);
            const m = Math.floor((left % 3600) / 60);
            const s = left % 60;
            const pad = (v) => String(v).padStart(2, '0');
            return pad(h) + ':' + pad(m) + ':' + pad(s);
        },
        format(value) { return new Intl.NumberFormat('ru-RU').format(value || 0); },
        txTitle(type) {
            return {
                deposit: 'Пополнение счёта',
                withdraw: 'Снятие со счёта',
                interest: 'Начисление 5%',
                invest: 'Вложение во вклад',
                invest_withdraw: 'Вывод со вклада',
                auto_invest: 'Авто-инвестирование',
            }[type] || 'Операция';
        },
        txIcon(type) {
            return {
                deposit: '📥',
                withdraw: '📤',
                interest: '📈',
                invest: '💼',
                invest_withdraw: '🏦',
                auto_invest: '⚡',
            }[type] || '•';
        },
        // Знак суммы выводится относительно основного банковского счёта:
        // доход на счёт — «+», уход средств со счёта (включая вложение во вклад) — «−».
        txSign(type) {
            return (type === 'deposit' || type === 'interest' || type === 'invest_withdraw') ? '+' : '-';
        },
        txTone(type) {
            // Изменение баланса основного счёта: пополнение и возврат со вклада — изумрудный,
            // снятие и вложение — янтарный, проценты — яркий изумрудный.
            if (type === 'deposit' || type === 'invest_withdraw') return 'text-emerald-400';
            if (type === 'interest') return 'text-emerald-300';
            if (type === 'withdraw' || type === 'invest' || type === 'auto_invest') return 'text-amber-400';
            return 'text-slate-300';
        },
        async load() {
            if (seed && seed.invested !== undefined) {
                this.applySummary(seed);
            }
            const data = await Game.get('/game/bankState');
            if (data.success) {
                this.applySummary(data);
            }
            await this.loadTransactions();
            await this.loadInvestmentHistory();

            // Живой обратный отсчёт до следующего начисления.
            if (!this._ticker) {
                this._ticker = setInterval(() => { this.now = Date.now(); }, 1000);
            }
        },
        /** Применить сводку Банка/вклада из `seed` или ответа AJAX. */
        applySummary(d) {
            if (!d) return;
            if (d.gold !== undefined) this.gold = d.gold;
            if (d.bank !== undefined) this.bank = d.bank;
            if (d.invested !== undefined) this.invested = d.invested;
            if (d.invest_max !== undefined) this.investMax = d.invest_max;
            if (d.total_interest_earned !== undefined) this.totalInterest = d.total_interest_earned;
            if (d.auto_invest_percent !== undefined) this.autoInvestPercent = d.auto_invest_percent;
            if (d.next_payout_timestamp !== undefined) {
                this.nextPayoutTimestamp = d.next_payout_timestamp;
                this.secondsLeft = d.next_payout_in || 0;
                this.now = Date.now();
            }
            if (d.next_payout_amount !== undefined) this.nextPayoutAmount = d.next_payout_amount;
        },
        async loadTransactions(targetPage = 1) {
            const response = await fetch('/game/bankTransactions?page=' + targetPage, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            const data = await response.json();
            if (data.success) {
                this.transactions = data.transactions;
                this.page = data.pagination.current;
                this.totalPages = Math.max(1, Math.ceil(data.pagination.total / data.pagination.per_page));
            }
        },
        async submit(url) {
            const amount = url.includes('deposit') ? this.depositAmount : this.withdrawAmount;
            if (this.busy) return;
            this.busy = true;
            try {
                const data = await Game.post(url, {amount: amount}, 0);
                this.message = data.message || 'Операция не выполнена';
                if (data.success) {
                    this.gold = data.gold; this.bank = data.bank;
                    this.depositAmount = ''; this.withdrawAmount = '';
                    await this.loadTransactions(this.page);
                }
            } finally {
                this.busy = false;
            }
        },
        /** Подставить в поле ровно недостающую до лимита сумму (в пределах счёта). */
        fillToLimit() {
            const amount = this.limitFillAmount;
            if (amount <= 0) return;
            this.investAmount = amount;
        },
        async invest() {
            if (this.busy) return;
            const amount = parseInt(this.investAmount, 10) || 0;
            if (amount <= 0) { this.message = 'Укажите сумму больше нуля'; return; }
            this.busy = true;
            try {
                const data = await Game.post('/bank/invest', {amount: amount}, 0);
                this.message = data.message || 'Операция не выполнена';
                if (data.success) {
                    this.applySummary(data);
                    this.investAmount = '';
                    await this.loadTransactions(this.page);
                    await this.loadInvestmentHistory();
                }
            } finally {
                this.busy = false;
            }
        },
        async investWithdraw() {
            if (this.busy) return;
            const amount = parseInt(this.investAmount, 10) || 0;
            if (amount <= 0) { this.message = 'Укажите сумму больше нуля'; return; }
            this.busy = true;
            try {
                const data = await Game.post('/bank/invest/withdraw', {amount: amount}, 0);
                this.message = data.message || 'Операция не выполнена';
                if (data.success) {
                    this.applySummary(data);
                    this.investAmount = '';
                    await this.loadTransactions(this.page);
                    await this.loadInvestmentHistory();
                }
            } finally {
                this.busy = false;
            }
        },
        /** Сохранить процент авто-инвестирования без перезагрузки страницы. */
        async setAutoInvest(percent) {
            if (this.autoInvestBusy || this.autoInvestPercent === percent) return;
            this.autoInvestBusy = true;
            try {
                const data = await Game.post('/bank/invest/settings', {percent: percent}, 0);
                if (data.success) {
                    this.applySummary(data);
                    if (data.message) Game.toast(data.message, 'success');
                } else {
                    Game.toast(data.message || 'Настройка не сохранена', 'error');
                }
            } finally {
                this.autoInvestBusy = false;
            }
        },
        /** Переключить масштаб графика: 24ч / 7д / всё время. */
        async setChartPeriod(period) {
            if (this.chartPeriod === period) return;
            this.chartPeriod = period;
            await this.loadInvestmentHistory();
        },
        async loadInvestmentHistory() {
            const data = await Game.get('/game/bankInvestmentHistory?period=' + encodeURIComponent(this.chartPeriod));
            if (!data.success) return;
            this.chartPoints = data.points || [];
            this.invested = data.current !== undefined ? data.current : this.invested;
            this.$nextTick(() => this.renderChart());
        },
        renderChart() {
            if (typeof Chart === 'undefined' || !this.$refs.chartCanvas) return;

            const labels = this.chartPoints.map((p) => {
                const d = new Date((p.at || '').replace(' ', 'T'));
                return isNaN(d) ? '' : d.toLocaleDateString('ru-RU', {day: '2-digit', month: '2-digit'}) + ' ' + d.toLocaleTimeString('ru-RU', {hour: '2-digit', minute: '2-digit'});
            });
            const values = this.chartPoints.map((p) => p.balance);

            // Живое обновление: переиспользуем уже созданный Chart, данные подменяем на месте.
            if (this.chart) {
                this.chart.data.labels = labels;
                this.chart.data.datasets[0].data = values;
                this.chart.update();
                return;
            }

            if (!values.length) return;

            const ctx = this.$refs.chartCanvas.getContext('2d');
            const gradient = ctx.createLinearGradient(0, 0, 0, 200);
            gradient.addColorStop(0, 'rgba(52, 211, 153, 0.28)');
            gradient.addColorStop(1, 'rgba(52, 211, 153, 0.00)');

            this.chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'На вкладе',
                        data: values,
                        borderColor: '#34d399',
                        backgroundColor: gradient,
                        borderWidth: 2,
                        fill: true,
                        tension: 0.32,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        pointBackgroundColor: '#10b981',
                        pointBorderColor: '#141414',
                        pointBorderWidth: 2,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {mode: 'index', intersect: false},
                    animation: {duration: 400},
                    plugins: {
                        legend: {display: false},
                        tooltip: {
                            backgroundColor: '#141414',
                            borderColor: 'rgba(255, 255, 255, 0.08)',
                            borderWidth: 1,
                            titleColor: '#f5f5f5',
                            bodyColor: '#d4d4d4',
                            padding: 10,
                            displayColors: false,
                            callbacks: {
                                label: (item) => ' ' + new Intl.NumberFormat('ru-RU').format(item.parsed.y) + ' золота',
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: {color: 'rgba(255, 255, 255, 0.06)'},
                            border: {display: false},
                            ticks: {color: '#737373', maxRotation: 0, autoSkip: true, maxTicksLimit: 6, font: {size: 10}},
                        },
                        y: {
                            beginAtZero: true,
                            grid: {color: 'rgba(255, 255, 255, 0.06)'},
                            border: {display: false},
                            ticks: {
                                color: '#737373', font: {size: 10},
                                callback: (v) => new Intl.NumberFormat('ru-RU', {notation: 'compact', maximumFractionDigits: 1}).format(v),
                            },
                        },
                    },
                },
            });
        },
    };
}
</script>

<?= $this->endSection() ?>
