<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<?php
// Сокращение золота на сервере — та же логика, что Game.fmt() в public/js/game.js.
// до 999999 — как есть; 1e6+ — «млн» (2 знака, усечение); 1e9+ — «млрд» (3 знака, усечение).
$gold_raw  = (int) $character->gold;
$gold_dec  = $gold_raw <= 999999999 ? 2 : 3;
$gold_num  = $gold_raw <= 999999
    ? $gold_raw
    : ($gold_raw <= 999999999 ? floor($gold_raw / 1e6 * 100) / 100 : floor($gold_raw / 1e9 * 1000) / 1000);
$gold_text = rtrim(rtrim(number_format($gold_num, $gold_dec, '.', ''), '0'), '.')
    . ($gold_raw <= 999999 ? '' : ($gold_raw <= 999999999 ? 'млн' : 'млрд'));
?>

<div class="relative mt-2 rounded-lg overflow-hidden min-h-[38rem] flex flex-col p-6" style="background: linear-gradient(to bottom, rgba(0,0,0,0.88), rgba(0,0,0,0.65)), url('<?= esc($location->image ?? '/img/locations/quiet_valley.png') ?>'); background-size: cover; background-position: bottom center;">
    <div class="flex flex-col flex-1" x-data="gameDashboard(<?= (int) $character->energy ?>, <?= $gold_raw ?>, <?= (int) ($character->mining_level ?? 1) ?>, <?= (int) ($character->mining_xp ?? 0) ?>)">
    <div class="space-y-4">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-white"><?= esc($character->name) ?></h1>
            <p class="text-sm text-slate-300">Уровень <span id="st-level"><?= esc($character->level) ?></span></p>
            <p class="text-xs text-amber-300/90 font-semibold mt-0.5 inline-flex items-center gap-1">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                <?= esc($location->name ?? 'Тихая долина') ?>
            </p>
        </div>
        <div class="text-right">
            <p class="text-2xl font-bold text-amber-400" :title="String(gold)"><span x-text="fmtGold(gold)"><?= esc($gold_text) ?></span> <img src="/img/misc/coin.png" class="inline-block w-4 h-4 align-middle object-contain" alt="золото"></p>
            <p class="text-xs text-slate-400">золото</p>
        </div>
    </div>

    <div>
        <div class="flex items-center justify-between h-5 mb-1.5 text-xs leading-none text-slate-400">
            <span class="inline-flex items-center gap-1.5 leading-none">Опыт</span>
            <span id="st-xp" class="tabular-nums"><?= esc($character->xp) ?> / <?= esc($xp_needed) ?></span>
        </div>
        <div class="w-full">
            <div class="h-2 bg-slate-700 rounded-full overflow-visible">
                <div id="bar-xp" class="h-full bg-purple-500 rounded-full xp-glow"
                    style="width: <?= esc($xp_percent) ?>%"></div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-4">
        <div>
            <div class="flex items-center justify-between h-5 mb-1.5 text-xs leading-none text-slate-400">
                <span class="inline-flex items-center gap-1.5 leading-none"><img src="/img/misc/Heart.png" alt="здоровье" class="w-4 h-4 object-contain shrink-0 block">Здоровье</span>
                <span id="st-hp" class="tabular-nums"><?= esc($character->hp) ?> / <?= esc($character->max_hp) ?></span>
            </div>
            <div class="h-2 rounded-full overflow-hidden bg-slate-700">
                <div id="bar-hp" class="h-full bg-red-500 rounded-full" style="width: <?= esc($hp_percent) ?>%"></div>
            </div>
        </div>
        <div>
            <div class="flex items-center justify-between h-5 mb-1.5 text-xs leading-none text-slate-400">
                <span class="inline-flex items-center gap-1.5 leading-none"><img src="/img/misc/energy.png" alt="энергия" class="w-4 h-4 object-contain shrink-0 block">Энергия</span>
                <span id="st-energy" class="tabular-nums"><?= esc($character->energy) ?> / <?= esc($character->max_energy) ?></span>
            </div>
            <div class="h-2 rounded-full overflow-hidden bg-slate-700">
                <!-- Цвет синхронизирован с баром энергии в панели профиля (#eab308 = bg-yellow-500) -->
                <div id="bar-energy" class="h-full bg-yellow-500 rounded-full" style="width: <?= esc($energy_percent) ?>%"></div>
            </div>
        </div>
    </div>
    </div>

    <div class="my-auto pt-4 space-y-4">
    <div class="walk-event-panel bg-neutral-950/85 backdrop-blur-sm border border-neutral-800 rounded-xl min-h-[11rem] flex flex-col items-center justify-center text-center px-8 py-8">
        <div class="text-sm text-slate-300 w-full">
            <template x-if="event && event.type === 'monster'">
                <div class="text-center space-y-2 w-full max-w-md mx-auto">
                    <div class="w-32 h-32 flex items-center justify-center mx-auto">
                        <img x-show="Game.isImage(event.battle.emoji)" x-bind:src="event.battle.emoji" x-bind:alt="event.battle.name" class="w-32 h-32 object-contain shrink-0">
                        <div x-show="!Game.isImage(event.battle.emoji)" class="text-6xl leading-none" x-text="event.battle.emoji"></div>
                    </div>
                    <p class="font-bold text-lg" x-text="event.battle.name"></p>
                    <p class="text-xs text-slate-400" x-text="'Уровень ' + event.battle.level"></p>
                    <div class="w-full max-w-md mx-auto">
                        <div class="h-2 bg-slate-700 rounded-full overflow-hidden">
                            <div class="h-full bg-orange-500 rounded-full" :style="'width:' + monsterPct() + '%'"></div>
                        </div>
                    </div>
                    <p class="text-xs text-slate-500 w-full max-w-md mx-auto" x-text="event.battle.monster_hp + ' / ' + event.battle.hp"></p>
                    <div class="w-full max-w-md mx-auto flex items-center justify-center gap-3 mt-4">
                        <a :href="event.battle_url || '/game/battle'" class="flex-1 px-5 py-2.5 whitespace-nowrap rounded-lg bg-red-500 hover:bg-red-600 text-white font-bold inline-flex items-center justify-center gap-1.5"><img src="/img/misc/fight.png" class="w-4 h-4 shrink-0 object-contain" alt=""> Атаковать</a>
                        <button type="button" class="flex-1 px-5 py-2.5 whitespace-nowrap rounded-lg bg-slate-700 hover:bg-slate-600 text-slate-100 font-bold inline-flex items-center justify-center gap-1.5" @click="doAction('/game/skip')"><img src="/img/misc/right_arrow.png" class="w-4 h-4 shrink-0 object-contain" alt=""> Пропустить</button>
                    </div>
                </div>
            </template>
            <template x-if="event && event.type === 'material'">
                <div class="text-center space-y-2 w-full max-w-md mx-auto">
                    <div class="w-20 h-20 flex items-center justify-center mx-auto">
                        <img :src="event.deposit_image || '/img/ores/copper_deposit.png'" :alt="event.deposit_name || 'Залежь'" class="w-16 h-16 object-contain shrink-0">
                    </div>
                    <p class="font-bold text-lg text-white" x-text="event.deposit_name || event.title"></p>
                    <p class="text-xs" :class="'rarity-' + (event.ore_rarity || 'common')" x-text="'Уровень ' + (event.ore_level || 1) + ' • ' + rarityLabel(event.ore_rarity || 'common')"></p>
                    <p class="text-xs text-slate-400" x-text="event.message"></p>
                    <div class="flex justify-center mt-3">
                        <button type="button" :disabled="event.depleted" class="w-full max-w-xs py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-bold disabled:opacity-40 disabled:cursor-not-allowed inline-flex items-center justify-center gap-1.5" @click="openMining()"><img src="/img/tools/stone_pickaxe.png" class="w-4 h-4 shrink-0 object-contain" alt=""> Добыть</button>
                    </div>
                </div>
            </template>
            <template x-if="event && event.type !== 'monster' && event.type !== 'material' && event.type !== 'ore'">
                <div x-ref="eventBox" class="max-w-xl mx-auto flex items-center justify-center">
                    <p :class="eventClass()" class="text-typewriter leading-relaxed"><span x-text="typedText"></span><span x-show="typing" class="tw-caret" aria-hidden="true"></span></p>
                </div>
            </template>
            <template x-if="event && event.type === 'ore'">
                <div class="text-center space-y-2 w-full max-w-md mx-auto">
                    <div class="w-20 h-20 flex items-center justify-center mx-auto">
                        <template x-if="Game.isImage(event.ore_image || event.emoji)">
                            <img x-bind:src="event.ore_image || event.emoji" alt="" class="w-16 h-16 object-contain shrink-0">
                        </template>
                        <template x-if="!Game.isImage(event.ore_image || event.emoji)">
                            <div class="text-5xl leading-none" x-text="event.ore_image || event.emoji"></div>
                        </template>
                    </div>
                    <p class="font-bold text-lg" :class="rarityText(event.ore_rarity || event.rarity)" x-text="event.ore_name || event.message"></p>
                    <p class="text-xs text-slate-400" x-text="'Ур. ' + (event.ore_level || 1) + ' • ' + rarityLabel(event.ore_rarity || event.rarity)"></p>
                    <p class="text-xs text-slate-500" x-text="event.message"></p>
                </div>
            </template>
        </div>
    </div>

    <div class="space-y-3">
        <div class="relative">
            <button type="button" :disabled="walking || typing"
                class="w-full max-w-[340px] mx-auto py-3 px-8 flex items-center justify-center gap-2 rounded-[12px] bg-[#F4B89A] hover:bg-[#F7C6AE] text-[#231712] font-semibold text-lg transition-colors duration-200 ease-in-out disabled:opacity-40 disabled:cursor-not-allowed"
                @click="doAction('/game/walk')">
                <span x-show="!walking"><span class="walk-sprite" aria-hidden="true"></span> Прогулка</span>
                <span x-show="walking" x-cloak>Идём…</span>
            </button>
            <div x-show="walking" x-cloak class="w-full max-w-[340px] mx-auto h-1 rounded-lg bg-slate-700 overflow-hidden mt-1.5">
                <div class="h-1 bg-emerald-400 rounded-lg ring-run"></div>
            </div>
        </div>
    </div>
    </div>

<div x-show="miningOpen" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/70 p-4" @click.self="closeMining()">
    <div class="w-full max-w-md rounded-xl bg-neutral-900 border border-neutral-700 p-6 relative shadow-2xl">
        <button type="button" class="absolute top-3 right-3 text-2xl text-slate-400 hover:text-white" @click="closeMining()">×</button>
        <div class="text-center"><img :src="event?.ore_image || '/img/ores/copper_ore.png'" class="w-20 h-20 object-contain mx-auto" :alt="event?.ore_name || 'Руда'"><div class="text-lg font-bold" :class="rarityText(event?.ore_rarity || 'common')" x-text="event?.ore_name || 'Медная руда'"></div><div class="text-white font-semibold">Горное дело</div><div class="text-sm text-slate-400" x-text="'Уровень ' + (event?.ore_level || 1)"></div></div>
        <div class="mt-5 text-sm"><div class="flex justify-between border-b border-neutral-700 py-2"><span>Уровень горного дела</span><b x-text="event?.mining_level ?? 1"></b></div><div class="flex justify-between border-b border-neutral-700 py-2"><span>Экипировано</span><span class="flex items-center gap-1" :class="(event?.pickaxe) ? 'rarity-' + event.pickaxe.rarity : 'text-slate-500'"><img x-show="event?.pickaxe" :src="event?.pickaxe ? event.pickaxe.image : ''" class="w-5 h-5 object-contain"><span x-text="event?.pickaxe ? event.pickaxe.name : 'Кирка не надета'"></span></span></div><div class="flex justify-between py-2"><span>Осталось руды</span><b x-text="event?.remaining_strikes ?? 0"></b></div></div>
        <div class="mt-5"><div class="flex justify-between text-sm"><b x-text="miningPercent() + '%'" class="text-white"></b><span x-text="(Math.max(0, Number(event?.mining_xp_needed || 50) - Number(event?.mining_xp || 0)) + ' опыта осталось')" class="text-slate-400"></span></div><div class="h-2 bg-neutral-700 rounded-full mt-2"><div class="h-full bg-emerald-500 rounded-full" :style="'width:' + miningPercent() + '%' "></div></div></div>
        <button type="button" @click="mine('/mining/mine', 'single')" :disabled="busy || miningCooldown > 0 || !event?.pickaxe || !event?.remaining_strikes" class="mt-6 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold w-full py-2.5 rounded-lg disabled:opacity-40 disabled:cursor-not-allowed">
            <template x-if="miningCooldown > 0 && miningMode === 'single'"><span>Добываем...</span></template>
            <template x-if="!(miningCooldown > 0 && miningMode === 'single')"><span class="inline-flex items-center justify-center gap-1.5"><img src="/img/tools/stone_pickaxe.png" class="w-4 h-4 shrink-0 object-contain" alt="">Добыть</span></template>
        </button>
        <button type="button" @click="mine('/mining/mine-all', 'all')" :disabled="busy || miningCooldown > 0 || !event?.pickaxe || energy < 1 || !event?.remaining_strikes" class="bg-neutral-700 hover:bg-neutral-600 text-neutral-200 font-medium w-full py-2 rounded-lg mt-2 disabled:opacity-40 disabled:cursor-not-allowed">
            <template x-if="miningCooldown > 0 && miningMode === 'all'"><span>Добываем...</span></template>
            <template x-if="!(miningCooldown > 0 && miningMode === 'all')"><span>Добыть всё (Энергия: <span x-text="energy"></span>)</span></template>
        </button>
        <template x-if="miningCooldown > 0" :key="miningBarKey">
            <div class="h-1 bg-neutral-700/70 rounded-full overflow-hidden mt-2 mb-1">
                <div class="h-1 bg-emerald-400 rounded-full mining-cooldown-run" :style="'animation-duration:' + miningCooldown + 's'"></div>
            </div>
        </template>
        <p class="text-center text-xs text-slate-500 mt-2">Обычная добыча не тратит энергию · «Добыть всё» расходует 1 энергию за руду</p>
        <p class="text-center text-xs text-slate-500 mt-1">Добытая руда отправляется в Хранилище</p>
    </div>
</div>

<template x-if="toastMining"><div x-cloak class="fixed top-4 left-4 z-50 bg-neutral-900/95 border border-neutral-700 rounded-xl px-3.5 py-2.5 shadow-2xl flex items-center gap-3"><div class="relative"><img :src="toastMining.image" class="w-9 h-9 object-contain"><span class="absolute -bottom-1 -left-1 bg-indigo-600 text-[10px] rounded px-1" x-text="toastMining.count + 'x'"></span></div><div class="text-xs"><div class="text-white font-medium">Добыто: +<span x-text="toastMining.count"></span> <span x-text="toastMining.name"></span> <span class="text-slate-400">(в хранилище)</span></div><div class="text-emerald-300">⛏️ +<span x-text="toastMining.miningXp"></span> Опыта горного дела</div><div x-show="toastMining.levelUp" class="text-amber-300">Уровень горного дела повышен до <span x-text="event?.mining_level ?? 1"></span>!</div></div></div></template>

</div>
</div>

<style>
    .ring-run {
        animation: barFill 3s linear forwards;
        width: 0%;
    }
    @keyframes barFill {
        from { width: 0%; }
        to   { width: 100%; }
    }
    .event-anim {
        animation: fadeSlide .5s ease;
    }
    .log-enter {
        animation: fadeSlide .5s ease;
    }
    .mining-cooldown-run {
        animation: barFill 2s linear forwards;
        width: 0%;
    }
    /* Мигающий курсор «печатной машинки» */
    .tw-caret {
        display: inline-block;
        width: 0.5ch;
        margin-left: 1px;
        border-right: 2px solid currentColor;
        animation: twBlink .9s steps(1) infinite;
    }
    @keyframes twBlink {
        0%, 50% { opacity: 1; }
        50.01%, 100% { opacity: 0; }
    }
    /* Посимвольное раскрытие текста в плашке под прогулкой: аккуратный перенос
       слов и резерв высоты, чтобы блок не «прыгал» при добавлении строк. */
    .text-typewriter {
        white-space: pre-wrap;
        overflow-wrap: break-word;
        word-break: break-word;
        min-height: calc(4 * 1.625em);
        width: 100%;
    }
    /* Резерв под содержимое плашки: смена короткой строки на длинную (и обратно)
       не меняет высоту панели и не дёргает кнопку «Прогулка». */
    .walk-event-panel { min-height: 11rem; }
    @media (prefers-reduced-motion: reduce) {
        .tw-caret { animation: none; }
    }
    @keyframes fadeSlide {
        from { opacity: 0; transform: translateY(6px); }
        to   { opacity: 1; transform: translateY(0); }
    }
</style>
<script>
function gameDashboard(initialEnergy, initialGold, initialMiningLevel, initialMiningXp) {
    return {
        energy: initialEnergy,
        gold: Math.floor(Number(initialGold) || 0),
        walking: false,
        // isProcessing — запрос в полёте; typing — идёт печать текста.
        // Пока любой из них активен, новые действия блокируются (нет гонки запросов
        // и «накладывания» строк при сворачивании/возврате на вкладку).
        isProcessing: false,
        typing: false,
        typedText: '',
        event: { type: 'text', message: 'Нажми «Прогулка», чтобы отправиться в путь.' },
        miningOpen: false, busy: false, toastMining: null, miningTimer: null,
        miningCooldown: 0, miningCooldownTimer: null, miningBarKey: 0, miningMode: null,
        // Таймеры анимации/кулдаунов — все очищаются в destroyTimers().
        _typeTimer: null,
        _typeRaf: null,
        _typeToken: 0,
        _walkTimer: null,
        _walkDeadline: null,
        _resumeTyping: false,
        _pollTimer: null,
        _onVisibility: null,

        // ---------- Печатная машинка ----------
        // Немедленно останавливает текущую печать (сброс очереди колбэков).
        stopTyping() {
            this._typeToken += 1;
            clearTimeout(this._typeTimer);
            if (this._typeRaf && typeof cancelAnimationFrame === 'function') {
                cancelAnimationFrame(this._typeRaf);
            }
            this._typeRaf = null;
            this._typeTimer = null;
            this.typing = false;
        },

        /** Сколько миллисекунд осталось до конца текущего такта прогулки. */
        walkRemainingMs() {
            if (!this._walkDeadline) return 0;
            return Math.max(0, this._walkDeadline - Date.now());
        },

        /**
         * Посимвольный вывод текста, синхронный с тактом прогулки.
         *
         * Прогресс считается по фактическому времени (requestAnimationFrame),
         * поэтому строка раскрывается равномерно за `duration` мс — от первого
         * символа до конца такта — без рывков и без «обгона» полоски. Шаг
         * ограничен безопасными границами (25–60 мс на символ): короткая фраза
         * не тормозит, длинная не обрывается на середине.
         *
         * @param {string} full         Полный текст события.
         * @param {number} durationMs   Длительность раскрытия (по умолчанию — остаток такта).
         */
        typeText(full, durationMs = null) {
            this.stopTyping();
            const text = typeof full === 'string' ? full : '';
            this.typedText = '';
            if (!text) return;

            if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                this.typedText = text;
                return;
            }

            // Планируемое время: либо явно переданное, либо остаток такта прогулки.
            const budget = Number(durationMs) > 0 ? Number(durationMs) : this.walkRemainingMs() || 1200;
            // Безопасные границы на тик: минимум 25 мс, максимум 60 мс.
            const minStep = 25;
            const maxStep = 60;
            const idealStep = budget / Math.max(1, text.length);
            const step = Math.min(maxStep, Math.max(minStep, idealStep));
            const duration = Math.min(budget, text.length * step);

            const token = ++this._typeToken;
            const start = performance.now();
            this.typing = true;

            const frame = (now) => {
                if (token !== this._typeToken) return;
                const progress = Math.min(1, (now - start) / duration);
                const count = Math.min(text.length, Math.ceil(text.length * progress));
                this.typedText = text.slice(0, count);
                if (count >= text.length) {
                    this.typing = false;
                    this._typeRaf = null;
                    // Печать завершилась в норме — страховочный таймер снимаем.
                    clearTimeout(this._typeTimer);
                    this._typeTimer = null;
                    return;
                }
                // Безопасный резерв: даже если браузер дросселирует кадры в фоне,
                // текст дозаполняется таймером, а не «вываливается» разом.
                this._typeRaf = requestAnimationFrame(frame);
            };
            this._typeRaf = requestAnimationFrame(frame);

            // Страховка от заморозки rAF (скрытая вкладка/дросселинг): допечатать к концу бюджета.
            this._typeTimer = setTimeout(() => {
                if (token !== this._typeToken) return;
                this.typedText = text;
                this.typing = false;
                this._typeTimer = null;
                if (this._typeRaf && typeof cancelAnimationFrame === 'function') cancelAnimationFrame(this._typeRaf);
                this._typeRaf = null;
            }, duration + 120);
        },

        // ---------- Таймеры ----------
        destroyTimers() {
            this.stopTyping();
            clearTimeout(this.miningTimer); this.miningTimer = null;
            clearTimeout(this._walkTimer); this._walkTimer = null;
            clearTimeout(this.miningCooldownTimer); this.miningCooldownTimer = null;
            clearInterval(this._pollTimer); this._pollTimer = null;
            this._walkDeadline = null;
            if (this._typeRaf && typeof cancelAnimationFrame === 'function') cancelAnimationFrame(this._typeRaf);
            this._typeRaf = null;
            if (this._onVisibility) {
                document.removeEventListener('visibilitychange', this._onVisibility);
                this._onVisibility = null;
            }
        },

        startMiningCooldown(sec) {
            this.stopMiningCooldown();
            const s = Math.max(0.2, Number(sec) || 2);
            this.miningCooldown = s;
            this.miningBarKey += 1;
            this.miningCooldownTimer = setTimeout(() => this.stopMiningCooldown(), s * 1000);
        },
        stopMiningCooldown() {
            clearTimeout(this.miningCooldownTimer);
            this.miningCooldownTimer = null;
            this.miningCooldown = 0;
            this.miningMode = null;
        },
        openMining() { if (this.event && !this.event.depleted) this.miningOpen = true; },
        /**
         * Закрыть окно залежи. Возврат в прогулку не должен ни «выстреливать»
         * строкой целиком, ни оставлять её обрезанной: если печать ещё идёт,
         * она продолжается до конца штатным кадровым циклом typeText().
         */
        closeMining(fast = false) {
            this.miningOpen = false;
            if (fast) return;
            // Дописать оставшуюся часть за короткий срок (плавно, но без ожидания такта).
            const text = this.event && typeof this.event.message === 'string' ? this.event.message : '';
            if (text && this.typing && this.typedText.length < text.length) {
                this.typeText(text, 700);
            }
        },
        miningPercent() {
            const xp = this.event ? Number(this.event.mining_xp || 0) : 0;
            const needed = this.event ? Math.max(1, Number(this.event.mining_xp_needed || 50)) : 50;
            return Math.min(100, Math.round((xp / needed) * 100));
        },
        async mine(url, mode) {
            if (this.busy || this.isProcessing || this.miningCooldown > 0) return;
            if (!this.event || !this.event.session_hash) { Game.toast('Залежь недоступна', 'error'); return; }
            this.miningMode = mode || null;
            this.busy = true;
            this.isProcessing = true;
            this.startMiningCooldown(2);
            try {
                const data = await Game.post(url, { session_hash: this.event.session_hash }, 0);
                if (data._blocked) { this.busy = false; return; }
                if (data.cooldown) { this.startMiningCooldown(data.wait || 2); this.busy = false; return; }
                if (!data.success) { Game.toast(data.message || 'Не удалось добыть руду', 'error'); this.stopMiningCooldown(); this.busy = false; return; }
                this.event.remaining_strikes = data.remaining_strikes;
                this.event.depleted = data.depleted;
                this.event.mining_level = data.mining_level;
                this.event.mining_xp = data.mining_xp;
                this.event.mining_xp_needed = data.mining_xp_needed;
                this.energy = data.state.energy;
                Game.updateState(data.state);
                this.toastMining = { count: data.mined, miningXp: data.mining_xp_gained, levelUp: data.mining_level_up, name: this.event?.ore_name || 'Медная руда', image: this.event?.ore_image || '/img/ores/copper_ore.png' };
                clearTimeout(this.miningTimer); this.miningTimer = setTimeout(() => this.toastMining = null, 3500);
                if (data.depleted) {
                    // Жила исчерпана: закрываем окно и убираем карточку залежи,
                    // возвращая в плашку прогулки обычную подсказку. Печать идёт
                    // только через typeText() — без прямого присваивания текста.
                    this.miningOpen = false;
                    this.stopMiningCooldown();
                    // event замещается текстовым событием: карточка залежи гаснет
                    // (x-if), текстовая плашка печатает строку через typeText().
                    const doneLine = 'Залежь исчерпана. Отправляйся на новую прогулку — руды в этих краях ещё хватает.';
                    this.event = { type: 'text', message: doneLine };
                    this.animateEvent();
                    this.typeText(doneLine);
                }
            } catch (e) { Game.toast('Ошибка соединения', 'error'); this.stopMiningCooldown(); } finally { this.busy = false; this.isProcessing = false; }
        },

        monsterPct() {
            const b = this.event.battle;
            if (!b) return 0;
            return Math.max(0, Math.min(100, (b.monster_hp / b.hp) * 100));
        },

        // Сокращение золота: до 999999 — как есть, 1e6+ — «млн» (2 знака), 1e9+ — «млрд» (3 знака)
        fmtGold(n) {
            const num = Math.floor(Number(n) || 0);
            if (num <= 999999) return String(num);
            if (num <= 999999999) return String(Math.floor((num / 1e6) * 100) / 100) + 'млн';
            return String(Math.floor((num / 1e9) * 1000) / 1000) + 'млрд';
        },

        eventClass() {
            const map = {
                gold: 'text-amber-400', item: 'text-sky-300', key: 'text-yellow-300',
                nothing: 'text-slate-400', text: 'text-slate-300',
            };
            return map[this.event.type] || 'text-slate-300';
        },

        rarityText(r) {
            const map = {
                common: 'rarity-common', uncommon: 'rarity-uncommon', rare: 'rarity-rare',
                elite: 'rarity-elite', epic: 'rarity-epic', legendary: 'rarity-legendary',
                celestial: 'rarity-celestial', exotic: 'rarity-exotic', mythic: 'rarity-mythic',
                ancient: 'rarity-ancient-textured',
            };
            return map[r] || 'text-slate-200';
        },

        rarityLabel(r) {
            const labels = {
                common: 'Обычный', uncommon: 'Необычный', rare: 'Редкий',
                elite: 'Элитный', epic: 'Эпический', legendary: 'Легендарный',
                celestial: 'Небесный', exotic: 'Экзотический', mythic: 'Мифический',
                ancient: 'Древний',
            };
            return labels[r] || r || '';
        },

        animateEvent() {
            const el = this.$refs.eventBox;
            if (!el) return;
            el.classList.remove('event-anim');
            void el.offsetWidth;
            el.classList.add('event-anim');
        },

        startCooldown(ms = 3000) {
            this.walking = true;
            const bar = document.querySelector('.ring-run');
            if (bar) {
                bar.classList.remove('ring-run');
                bar.style.animationDuration = (ms / 1000) + 's';
                void bar.getBoundingClientRect();
                bar.classList.add('ring-run');
            }
            clearTimeout(this._walkTimer);
            // Дедлайн такта: по нему рассчитывается длительность печати текста,
            // чтобы фраза допечатывалась равномерно вместе с полоской прогресса.
            this._walkDeadline = Date.now() + ms;
            this._walkTimer = setTimeout(() => {
                this.walking = false;
                this._walkTimer = null;
            }, ms);
        },

        // Полный такт прогулки (совпадает с анимацией полоски .ring-run).
        WALK_STEP_MS: 3000,

        async doAction(url) {
            // Блокируем повторные клики и запросы, пока предыдущий не завершён
            // и пока не допечатался текст (синхронизация кнопки с анимацией).
            if (this.walking || this.isProcessing || this.typing) return;
            this.isProcessing = true;
            this.startCooldown(this.WALK_STEP_MS);
            try {
                const data = await Game.post(url);
                if (data._blocked) return;
                if (data.state) {
                    this.energy = data.state.energy;
                    this.gold = Math.floor(Number(data.state.gold) || 0);
                    Game.updateState(data.state);
                }
                // Возвращаясь из боя («Пропустить») или после залежи, клиент снова
                // попадает сюда — текст выводится ТОЛЬКО через typeText(), поэтому
                // никакая новая/возвращённая фраза не «выстреливает» разом.
                this.event = data;
                if (!this.event.message) this.event.message = '';
                const remain = Math.max(0, this.walkRemainingMs());
                this.typeText(this.event.message, remain > 0 ? remain : 900);
                this.animateEvent();
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.isProcessing = false;
            }
        },

        pollState() {
            if (document.hidden) return;
            Game.get('/game/state').then((state) => {
                if (!state || state.error || state.success === false) return;
                this.energy = state.energy;
                this.gold = Math.floor(Number(state.gold) || 0);
                Game.updateState(state);
            }).catch(() => {});
        },

        init() {
            this._pollTimer = setInterval(() => this.pollState(), 30000);
            // Стартовая подсказка печатается сразу (первая отрисовка без «залпа»).
            this.typeText(this.event && this.event.message ? this.event.message : '');
            this._onVisibility = () => {
                if (document.hidden) {
                    // Уходя со вкладки — завершаем такт (кнопка не должна остаться
                    // заблокированной), но строку НЕ показываем разом: печать
                    // возобновляется при возврате через typeText().
                    clearTimeout(this._walkTimer);
                    this._walkTimer = null;
                    this._walkDeadline = null;
                    this.walking = false;
                    // Кадровый цикл в фоне дросселируется — ставим на паузу,
                    // не выставляя typedText = полной строке.
                    if (this._typeRaf && typeof cancelAnimationFrame === 'function') cancelAnimationFrame(this._typeRaf);
                    this._typeRaf = null;
                    clearTimeout(this._typeTimer);
                    this._typeTimer = null;
                    this._resumeTyping = this.typing;
                    return;
                }
                // Вернувшись на вкладку — обновляем CSRF-токен и состояние.
                if (window.Game && Game.refreshCsrf) Game.refreshCsrf();
                this.pollState();
                // Незаконченную строку дописываем плавно с того же места.
                if (this._resumeTyping) {
                    this._resumeTyping = false;
                    const text = this.event && typeof this.event.message === 'string' ? this.event.message : '';
                    if (text) {
                        this.typing = true;
                        this.typeText(text, 1200);
                    }
                }
            };
            document.addEventListener('visibilitychange', this._onVisibility);
        },

        destroy() {
            this.destroyTimers();
        },
    };
}
</script>

<?= $this->endSection() ?>
