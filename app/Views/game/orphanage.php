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
                    <h2 class="text-base font-bold text-white">Личный дневной бафф</h2>
                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full"
                          :class="status.is_active ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/40' : 'bg-neutral-800 text-neutral-400 border border-neutral-700'"
                          x-text="status.is_active ? ('Активен · Тир ' + status.active_tier) : 'Не активен'"></span>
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

                <div class="mt-4">
                    <label class="block text-xs text-neutral-400 mb-1.5">Сумма пожертвования</label>
                    <div class="flex items-center rounded-xl border border-neutral-700 bg-neutral-950/70 px-3">
                        <img src="<?= base_url('img/misc/coin.png') ?>" class="w-4 h-4 object-contain shrink-0" alt="">
                        <input type="text" inputmode="numeric" x-model="amount" @keydown.enter.prevent="donate()"
                               class="w-full bg-transparent px-2 py-2.5 text-sm text-neutral-100 focus:outline-none tabular-nums"
                               placeholder="<?= (int) $status['min_donation'] ?>">
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="q in quickAmounts" :key="q">
                            <button type="button" @click="amount = String(q)"
                                    class="px-2.5 py-1 rounded-lg border border-neutral-700 bg-neutral-800/80 text-xs text-neutral-300 hover:bg-neutral-700 hover:text-white transition-colors"
                                    x-text="'+' + fmt(q)"></button>
                        </template>
                    </div>
                    <button type="button" @click="donate()" :disabled="busy"
                            class="mt-3 w-full px-4 py-2.5 rounded-xl bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold text-sm transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                        <span x-show="!busy">Пожертвовать</span>
                        <span x-show="busy" x-cloak>Отправляем…</span>
                    </button>
                    <p class="mt-2 text-[11px] text-neutral-500">Доступно золота: <span class="text-neutral-300 tabular-nums" x-text="fmt(status.gold_balance)"></span></p>
                </div>
            </div>

            <div class="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-5">
                <h2 class="text-base font-bold text-white">Ваши пожертвования</h2>
                <p class="mt-3 flex items-center gap-2 text-2xl font-bold text-amber-300">
                    <img src="<?= base_url('img/misc/coin.png') ?>" class="w-6 h-6 object-contain" alt="">
                    <span class="tabular-nums" x-text="fmt(status.total_all_time)"></span>
                </p>
                <p class="text-xs text-neutral-500 mt-1">Всего золота внесено вами за всё время.</p>

                <template x-if="status.recent && status.recent.length">
                    <div class="mt-4 pt-3 border-t border-neutral-800 space-y-1.5">
                        <p class="text-[11px] uppercase tracking-wider text-neutral-500">Последние пожертвования</p>
                        <template x-for="(r, i) in status.recent" :key="i">
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="truncate text-neutral-300" x-text="r.name"></span>
                                <span class="shrink-0 text-amber-300 tabular-nums" x-text="'+' + fmt(r.amount)"></span>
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
                    Бонус получает каждый, кто лично внёс минимум <span class="text-neutral-300" x-text="fmt(status.daily_min)"></span> золота за сутки. Чем выше закрытый уровень фонда, тем сильнее бафф.
                </p>
            </div>
        </div>
    </div>
</div>

<script>
function orphanagePage(initial) {
    const seed = initial || {};
    return {
        status: Object.assign({}, seed),
        amount: String(Number(seed.daily_min) || 25000),
        busy: false,
        countdown: '--:--:--',
        quickAmounts: [5000, 25000, 100000],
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
            return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0));
        },

        personalHint() {
            const s = this.status;
            if (s.is_active) return 'Бафф активен до конца суток.';
            if (Number(s.reached_tier) < 1) return 'Сначала общими усилиями нужно закрыть Уровень 1.';
            const left = Math.max(0, Number(s.daily_min) - Number(s.personal_today));
            return 'Внесите ещё ' + this.fmt(left) + ' золота, чтобы получить бафф.';
        },

        async donate() {
            if (this.busy) return;
            const amount = parseInt(String(this.amount || '').replace(/\D+/g, ''), 10) || 0;
            if (amount < (Number(this.status.min_donation) || 100)) {
                Game.toast('Введите сумму не меньше ' + this.fmt(this.status.min_donation || 100) + ' золота', 'error');
                return;
            }
            if (amount > Number(this.status.gold_balance || 0)) {
                Game.toast('Недостаточно золота', 'error');
                return;
            }
            this.busy = true;
            try {
                const data = await Game.post('/orphanage/donate', { amount: amount }, 0);
                if (data.message) Game.toast(data.message, data.success ? 'success' : 'error');
                if (data.status) this.applyStatus(data.status);
                if (data.success && data.state && window.Game && Game.updateState) Game.updateState(data.state);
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
