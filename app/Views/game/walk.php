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

// Фон сцены — только оригинальный биом из public/img/bg/ (tools/generate_bg.php).
$scene_bg_url = '/' . ltrim((string) ($scene_bg ?? 'img/bg/forest_whisper.png'), '/');
$scene_seed = [
    'name'        => $scene_name ?? $character->name,
    'tag'         => $scene_tag ?? ($character->tag ?? '0000'),
    'avatar'      => $scene_avatar ?? 'img/avatars/default.png',
    'bg'          => $scene_bg ?? 'img/bg/forest_whisper.png',
    'biome'       => $scene_biome ?? 'forest_whisper',
    'style'       => $scene_style ?? '',
    'class'       => $scene_class ?? '',
    'bonuses'     => $scene_bonuses ?? ['xp' => 0, 'gold' => 0, 'rarity' => 0],
    'locations'   => $scene_locations ?? [],
    'potions'     => $scene_potions ?? [],
    'maxBatch'    => (int) ($scene_max_batch ?? 10),
    'state'       => $scene_state ?? [],
];
?>

<div class="relative mt-2 rounded-lg overflow-hidden min-h-[38rem] xl:min-h-[42rem] flex flex-col p-4 sm:p-6">
    <!-- Неподвижный слой фона биома: отдельный absolute-слой с фиксированной геометрией,
         поэтому шаг прогулки, печать текста и карточка события картинку не зумируют. -->
    <div class="pointer-events-none absolute inset-0 bg-cover bg-center"
         style="background-image: url('<?= esc($scene_bg_url, 'attr') ?>'), linear-gradient(to bottom, #0a0a0c, #0f172a);"></div>
    <div class="pointer-events-none absolute inset-0"
         style="background: linear-gradient(to bottom, rgba(0,0,0,0.82), rgba(0,0,0,0.6));"></div>
    <div class="relative z-10 flex flex-col flex-1"
         x-data="gameDashboard(<?= (int) $character->energy ?>, <?= $gold_raw ?>, <?= (int) ($character->mining_level ?? 1) ?>, <?= (int) ($character->mining_xp ?? 0) ?>, <?= esc(json_encode($scene_seed, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), 'attr') ?>)">

    <!-- Верхняя полоса прогресса опыта и статы сцены -->
    <div class="space-y-2">
        <div class="relative">
            <div class="h-1.5 w-full rounded-full bg-slate-700/80 overflow-visible" :title="xpTooltip">
                <div id="bar-xp" class="h-full bg-purple-500 rounded-full xp-glow" style="width: <?= esc($xp_percent) ?>%"></div>
            </div>
            <p class="text-[11px] text-slate-400 text-center mt-1 tabular-nums" x-text="xpTooltip"></p>
        </div>

        <div class="flex items-start justify-between gap-3">
            <!-- Локация + здоровье/энергия -->
            <div class="rounded-xl bg-neutral-950/70 backdrop-blur-sm border border-neutral-800/80 px-3 py-2 space-y-1.5">
                <p class="text-xs text-amber-300/90 font-semibold inline-flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-5.5-7-11a7 7 0 1 1 14 0c0 5.5-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    <span id="scene-location"><?= esc($location->name ?? 'Тихая долина') ?></span>
                </p>
                <div class="flex items-center gap-3 text-[11px] leading-none text-slate-300">
                    <span class="inline-flex items-center gap-1" title="Здоровье">
                        <img src="/img/misc/Heart.png" alt="здоровье" class="w-3.5 h-3.5 object-contain shrink-0">
                        <span class="tabular-nums"><span id="st-hp"><?= esc($character->hp) ?></span> / <span x-text="scene.maxHp"><?= esc($character->max_hp) ?></span></span>
                    </span>
                    <span class="inline-flex items-center gap-1" title="Энергия">
                        <img src="/img/misc/energy.png" alt="энергия" class="w-3.5 h-3.5 object-contain shrink-0">
                        <span class="tabular-nums"><span id="st-energy"><?= esc($character->energy) ?></span> / <span x-text="scene.maxEnergy"><?= esc($character->max_energy) ?></span></span>
                    </span>
                </div>
            </div>

            <!-- Золото -->
            <div class="rounded-xl bg-neutral-950/70 backdrop-blur-sm border border-neutral-800/80 px-3 py-2 text-right">
                <p class="text-base font-bold text-amber-400 inline-flex items-center gap-1.5" :title="String(gold)">
                    <img src="/img/misc/coin.png" alt="золото" class="w-4 h-4 object-contain shrink-0">
                    <span x-text="fmtGold(gold)"><?= esc($gold_text) ?></span>
                </p>
                <p class="text-[10px] text-slate-400 uppercase tracking-wider">золото</p>
            </div>
        </div>
    </div>

    <!-- Центральный блок героя -->
    <div class="pt-6 flex flex-col items-center">
        <div class="relative w-16 h-16 rounded-full border-2 border-indigo-400/60 shadow-lg overflow-hidden bg-neutral-950/80">
            <span class="absolute inset-0 opacity-70" :style="heroRingBg()"></span>
            <img :src="heroAvatar()" class="relative w-full h-full object-contain p-0.5" style="image-rendering: pixelated;" alt="">
        </div>
        <div class="mt-2 rounded-xl bg-neutral-950/70 backdrop-blur-sm border border-neutral-800/70 px-4 py-1.5 text-center">
            <p class="text-sm font-bold leading-tight"
               :class="scene.class || ''"
               :style="scene.style || ''"><span x-text="scene.name"></span></p>
            <p class="text-[11px] leading-tight mt-0.5 text-slate-400">Уровень <span id="st-level"><?= esc($character->level) ?></span>
                <span class="text-neutral-400 font-normal" x-text="' · #' + scene.tag"></span></p>
        </div>

        <!-- Баффы от снаряжения и Приюта: капсулы + всплывающий поповер разбивки -->
        <div class="mt-3 relative inline-flex items-center justify-center gap-1.5" x-show="hasBonuses"
             @keydown.escape.window="bonusOpen = false"
             @mouseenter="bonusHover(true)" @mouseleave="bonusHover(false)">
            <template x-if="scene.bonuses.xp > 0">
                <button type="button" @click="toggleBonus()" :aria-expanded="bonusOpen"
                    class="px-2.5 py-1 rounded-full bg-purple-500/15 border border-purple-400/30 text-purple-300 text-[11px] font-semibold"
                    x-text="'+' + scene.bonuses.xp + '% Опыт'"></button>
            </template>
            <template x-if="scene.bonuses.gold > 0">
                <button type="button" @click="toggleBonus()" :aria-expanded="bonusOpen"
                    class="px-2.5 py-1 rounded-full bg-amber-500/15 border border-amber-400/30 text-amber-300 text-[11px] font-semibold"
                    x-text="'+' + scene.bonuses.gold + '% Золото'"></button>
            </template>
            <template x-if="scene.bonuses.rarity > 0">
                <button type="button" @click="toggleBonus()" :aria-expanded="bonusOpen"
                    class="px-2.5 py-1 rounded-full bg-sky-500/15 border border-sky-400/30 text-sky-300 text-[11px] font-semibold"
                    x-text="'+' + scene.bonuses.rarity + '% Шанс редкости'"></button>
            </template>

            <!-- Поповер разбивки: абсолютный слой поверх сцены, не влияет на поток документа -->
            <div x-show="bonusOpen" x-cloak x-transition.opacity.duration.150ms
                 @click.outside="bonusOpen = false"
                 class="absolute left-1/2 -translate-x-1/2 top-full mt-2 z-30 w-[min(20rem,calc(100vw-3rem))] max-w-xs rounded-xl border border-neutral-700/90 bg-neutral-950/95 px-3.5 py-2.5 text-xs shadow-2xl backdrop-blur-sm">
                <span class="absolute left-1/2 -translate-x-1/2 -top-1.5 w-3 h-3 rotate-45 bg-neutral-950 border-l border-t border-neutral-700/90"></span>
                <p class="text-[10px] uppercase tracking-wider text-neutral-500 mb-1.5">Бонусы Путешествия</p>
                <div class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 items-center">
                    <span class="text-neutral-400">Снаряжение</span>
                    <span class="text-neutral-200 tabular-nums">+<span x-text="bonusPart('gear', 'xp')"></span>% опыт · +<span x-text="bonusPart('gear', 'gold')"></span>% золото · +<span x-text="bonusPart('gear', 'rarity')"></span>% редкость</span>
                    <span class="text-amber-400">Приют</span>
                    <span class="text-amber-200 tabular-nums">+<span x-text="bonusPart('orphanage', 'xp')"></span>% опыт · +<span x-text="bonusPart('orphanage', 'gold')"></span>% золото · +<span x-text="bonusPart('orphanage', 'rarity')"></span>% редкость</span>
                </div>
                <div class="mt-1.5 pt-1.5 border-t border-neutral-800 flex items-center justify-between gap-3">
                    <span class="text-neutral-400">Итого</span>
                    <span class="font-semibold text-neutral-100 tabular-nums">+<span x-text="scene.bonuses.xp || 0"></span>% · +<span x-text="scene.bonuses.gold || 0"></span>% · +<span x-text="scene.bonuses.rarity || 0"></span>%</span>
                </div>
            </div>
        </div>

        <!-- Быстрые действия -->
        <div class="mt-3 flex flex-wrap items-center justify-center gap-2">
            <div class="relative">
                <button type="button" @click="togglePotions()"
                    class="px-3 py-1.5 rounded-lg bg-neutral-900/90 hover:bg-neutral-800 border border-neutral-700 text-slate-200 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors">
                    <img src="/img/misc/health_potion.png" alt="" class="w-3.5 h-3.5 object-contain">
                    Зелья
                    <span x-show="scene.potions.length" class="text-slate-500" x-text="'(' + scene.potions.length + ')'"></span>
                </button>
                <div x-show="potionsOpen" x-cloak @click.outside="potionsOpen = false"
                    class="absolute left-1/2 -translate-x-1/2 mt-2 z-30 w-64 rounded-xl bg-neutral-900 border border-neutral-700 shadow-2xl overflow-hidden">
                    <div class="px-3 py-2 border-b border-neutral-800 text-[11px] uppercase tracking-wider text-slate-400 font-semibold">Зелья в сумке</div>
                    <template x-if="!scene.potions.length">
                        <p class="px-3 py-3 text-xs text-slate-400 text-center">В сумке нет зелий. Купи их в аптеке.</p>
                    </template>
                    <template x-for="p in scene.potions" :key="p.inv_id">
                        <button type="button" @click="usePotion(p)"
                            :disabled="!canUsePotion(p) || potionBusy"
                            class="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-neutral-800 disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                            <img :src="p.icon" class="w-6 h-6 object-contain shrink-0" alt="">
                            <span class="min-w-0 flex-1">
                                <span class="block text-xs font-semibold text-slate-100 truncate" x-text="p.name"></span>
                                <span class="block text-[10px] text-slate-400" x-text="potionEffect(p) + ' · ×' + p.quantity"></span>
                            </span>
                        </button>
                    </template>
                </div>
            </div>
            <button type="button" @click="sprint()"
                :disabled="walking || typing || isProcessing || energy < 1"
                class="px-3 py-1.5 rounded-lg bg-neutral-900/90 hover:bg-neutral-800 border border-neutral-700 text-slate-200 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
                <img src="/img/misc/energy.png" alt="" class="w-3.5 h-3.5 object-contain">
                Спринт ×<span x-text="sprintSteps"></span>
            </button>
            <button type="button" @click="openLocations()"
                class="px-3 py-1.5 rounded-lg bg-neutral-900/90 hover:bg-neutral-800 border border-neutral-700 text-slate-200 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors">
                <img src="/img/misc/map.png" alt="" class="w-3.5 h-3.5 object-contain">
                Сменить локацию
            </button>
        </div>
    </div>

    <!-- Окно события и кнопка шага -->
    <div class="my-auto pt-5 space-y-3">
    <div class="walk-event-panel bg-neutral-950/85 backdrop-blur-sm border border-neutral-800/90 rounded-xl px-6 py-5 min-h-[11rem] max-w-xl mx-auto w-full flex flex-col items-center justify-center text-center shadow-xl">
        <h2 class="text-lg font-bold text-white mb-2" x-text="eventTitle()"></h2>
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
            <button type="button" :disabled="walking || typing || isProcessing"
                class="w-full max-w-[340px] mx-auto py-3 px-8 flex items-center justify-center gap-2 rounded-[12px] bg-[#F4B89A] hover:bg-[#F7C6AE] text-[#231712] font-semibold text-lg transition-colors duration-200 ease-in-out disabled:opacity-40 disabled:cursor-not-allowed"
                @click="doAction('/game/walk')">
                <span x-show="!walking"><span class="walk-sprite" aria-hidden="true"></span> Сделать шаг</span>
                <span x-show="walking" x-cloak>Идём…</span>
            </button>
            <div x-show="walking" x-cloak class="w-full max-w-[340px] mx-auto h-1 rounded-lg bg-slate-700 overflow-hidden mt-1.5">
                <div class="h-1 bg-emerald-400 rounded-lg ring-run"></div>
            </div>
        </div>
    </div>
    </div>

<!-- Смена локации прямо со сцены путешествия -->
<div x-show="locationsOpen" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center bg-black/70 p-4" @click.self="locationsOpen = false" @keydown.escape.window="locationsOpen = false">
    <div class="relative w-full max-w-lg rounded-xl bg-[#141414] border border-neutral-700 p-5 shadow-2xl">
        <button type="button" class="absolute top-3 right-3 text-2xl text-slate-400 hover:text-white" @click="locationsOpen = false">×</button>
        <h3 class="text-lg font-bold text-white mb-1">Сменить локацию</h3>
        <p class="text-xs text-slate-400 mb-4">Доступные направления. Переход списывает золото, если он платный.</p>
        <div class="space-y-2 max-h-[60vh] overflow-y-auto no-scrollbar">
            <template x-for="loc in scene.locations" :key="loc.id">
                <div class="flex items-center gap-3 rounded-lg border border-neutral-800 bg-neutral-900/70 px-3 py-2"
                     :class="loc.current ? 'border-amber-500/50' : ''">
                    <img :src="'/' + (loc.image || '').replace(/^\/+/, '')" class="w-10 h-10 rounded-lg object-cover shrink-0" alt="">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-slate-100 truncate" x-text="loc.name"></p>
                        <p class="text-[11px] text-slate-400" x-text="'Уровень ' + loc.min_level + (loc.travel_cost > 0 ? ' · ' + fmtGold(loc.travel_cost) + ' золота' : '')"></p>
                    </div>
                    <span x-show="loc.current" class="text-[11px] font-semibold text-amber-400 shrink-0">Здесь</span>
                    <span x-show="!loc.current && loc.wip" class="text-[11px] font-semibold text-slate-500 shrink-0">WIP</span>
                    <span x-show="!loc.current && !loc.wip && loc.locked" class="text-[11px] font-semibold text-red-400 shrink-0" x-text="'Нужен ' + loc.min_level"></span>
                    <button type="button" x-show="!loc.current && !loc.locked"
                        @click="travelTo(loc)" :disabled="travelBusy"
                        class="shrink-0 px-3 py-1.5 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-xs font-bold transition-colors disabled:opacity-40 disabled:cursor-not-allowed">
                        Перейти
                    </button>
                </div>
            </template>
        </div>
        <a href="/locations" class="mt-4 block text-center text-xs text-slate-400 hover:text-slate-200">Все локации и подробности →</a>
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
function gameDashboard(initialEnergy, initialGold, initialMiningLevel, initialMiningXp, seed = {}) {
    const base = (window.Game && Game.stateSeed) ? Game.stateSeed(seed.state || {}) : (seed.state || {});
    return {
        // Центральное состояние: персонаж (maxHp/maxEnergy), косметика, ник, баффы, локации, зелья.
        scene: {
            name: seed.name || '',
            tag: seed.tag || '0000',
            avatar: seed.avatar || 'img/avatars/default.png',
            bg: seed.bg || 'img/bg/forest_whisper.png',
            biome: seed.biome || 'forest_whisper',
            style: seed.style || '',
            class: seed.class || '',
            bonuses: seed.bonuses || { xp: 0, gold: 0, rarity: 0, gear: {}, orphanage: {} },
            locations: Array.isArray(seed.locations) ? seed.locations : [],
            potions: Array.isArray(seed.potions) ? seed.potions : [],
            maxBatch: Number(seed.maxBatch) || 10,
            xp: Number(base.xp) || 0,
            xpNeeded: Number(base.xpNeeded) || 0,
            hp: Number(base.hp) || 0,
            maxHp: Number(base.maxHp) || 0,
            maxEnergy: Number(base.maxEnergy) || 20,
            level: Number(base.level) || 1,
        },
        // Меню быстрых действий
        potionsOpen: false,
        bonusOpen: false,
        potionBusy: false,
        locationsOpen: false,
        travelBusy: false,
        energy: initialEnergy,
        gold: Math.floor(Number(initialGold) || 0),
        walking: false,
        // isProcessing — запрос в полёте; typing — идёт печать текста.
        // Пока любой из них активен, новые действия блокируются (нет гонки запросов
        // и «накладывания» строк при сворачивании/возврате на вкладку).
        isProcessing: false,
        typing: false,
        typedText: '',
        event: { type: 'text', message: 'Нажми «Сделать шаг», чтобы отправиться в путь.' },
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
                this.applySceneState(data.state);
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

        // ---------- Сцена путешествия ----------
        /** Тултип/подпись тонкой полосы опыта: «опыт / до след. уровня». */
        get xpTooltip() {
            const xp = Math.max(0, Number(this.scene.xp) || 0);
            const need = Math.max(0, Number(this.scene.xpNeeded) || 0);
            return Game.fmt(xp) + ' / ' + Game.fmt(need) + ' опыта до следующего уровня';
        },
        /** Фон круглого аватара героя (его же профильный фон). */
        heroRingBg() {
            const bg = String(this.scene.bg || '').replace(/^\/+/, '');
            return 'background-image: url("/' + bg + '"); background-size: cover; background-position: center;';
        },
        heroAvatar() {
            return '/' + String(this.scene.avatar || 'img/avatars/default.png').replace(/^\/+/, '');
        },
        get hasBonuses() {
            const b = this.scene.bonuses || {};
            return (Number(b.xp) || 0) > 0 || (Number(b.gold) || 0) > 0 || (Number(b.rarity) || 0) > 0;
        },
        /** Разбивка баффа: часть от снаряжения или от Приюта. */
        bonusPart(source, key) {
            const b = (this.scene.bonuses && this.scene.bonuses[source]) || {};
            return Number(b[key]) || 0;
        },
        /** Клик по капсуле: поповер разбивки открывается/закрывается, состав не прыгает. */
        toggleBonus() {
            this.bonusOpen = !this.bonusOpen;
        },
        /** Наведение на десктопе: показываем поповер, клик продолжает работать как переключатель. */
        bonusHover(inside) {
            if (window.matchMedia && window.matchMedia('(hover: hover)').matches) {
                this.bonusOpen = !!inside;
            }
        },
        /** Жирный заголовок окна события. */
        eventTitle() {
            const e = this.event || {};
            if (e.type === 'monster') return e.battle ? e.battle.name : 'Противник';
            if (e.type === 'material') return e.deposit_name || 'Залежь руды';
            if (e.type === 'ore') return e.ore_name || 'Находка';
            if (e.type === 'item') return 'Находка';
            return 'Начало приключения...';
        },
        /** Количество шагов для «Спринта»: не больше доступной энергии и лимита серии. */
        get sprintSteps() {
            const max = Math.max(1, Number(this.scene.maxBatch) || 10);
            return Math.max(1, Math.min(max, Number(this.energy) || 0));
        },
        potionEffect(p) {
            const v = Number(p && p.value) || 0;
            return p && p.stat === 'energy' ? '+' + v + ' энергии' : '+' + v + ' HP';
        },
        canUsePotion(p) {
            if (!p) return false;
            if (p.stat === 'hp') return Number(this.scene.hp) < Number(this.scene.maxHp);
            if (p.stat === 'energy') return Number(this.energy) < Number(this.scene.maxEnergy);
            return true;
        },
        togglePotions() {
            this.potionsOpen = !this.potionsOpen;
            if (this.potionsOpen) this.refreshPotions();
        },
        async refreshPotions() {
            try {
                const data = await Game.get('/game/walk/potions');
                if (data && data.success && Array.isArray(data.potions)) {
                    this.scene.potions = data.potions;
                    if (data.state) this.applySceneState(data.state);
                }
            } catch (e) { /* тихо: список остаётся прежним */ }
        },
        async usePotion(p) {
            if (this.potionBusy || !this.canUsePotion(p)) return;
            this.potionBusy = true;
            try {
                const data = await Game.post('/game/use', { inv_id: p.inv_id }, 0);
                if (data._blocked) return;
                if (!data.success) { Game.toast(data.message || 'Не удалось использовать зелье', 'error'); return; }
                const before = p.stat === 'hp' ? Number(this.scene.hp) : Number(this.energy);
                if (data.state) this.applySceneState(data.state);
                const after = p.stat === 'hp' ? Number(this.scene.hp) : Number(this.energy);
                const gained = Math.max(0, after - before);
                Game.toast('+' + gained + (p.stat === 'hp' ? ' HP' : ' энергии') + ' · ' + p.name, 'success');
                this.scene.potions = this.scene.potions
                    .map((it) => it.inv_id === p.inv_id ? { ...it, quantity: it.quantity - 1 } : it)
                    .filter((it) => it.quantity > 0);
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.potionBusy = false;
            }
        },
        /** Спринт: серия шагов (1 энергия за шаг); бой прерывает серию. */
        async sprint() {
            if (this.walking || this.isProcessing || this.typing) return;
            if (Number(this.energy) < 1) {
                Game.toast('Для спринта нужна энергия: 1 за шаг.', 'info');
                return;
            }
            this.isProcessing = true;
            this.startCooldown(this.WALK_STEP_MS);
            try {
                const data = await Game.post('/game/walk-batch', { steps: this.sprintSteps }, 0);
                if (data._blocked) return;
                if (data.state) this.applySceneState(data.state);
                if (!data.success) {
                    Game.toast(data.message || 'Не удалось выполнить спринт', data.type === 'no_energy' ? 'info' : 'error');
                    return;
                }
                this.event = data;
                if (!this.event.message) this.event.message = '';
                const remain = Math.max(0, this.walkRemainingMs());
                this.typeText(this.event.message, remain > 0 ? remain : 900);
                this.animateEvent();
                this.$nextTick(() => this.animateEvent());
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.isProcessing = false;
            }
        },
        openLocations() {
            this.locationsOpen = true;
        },
        async travelTo(loc) {
            if (this.travelBusy || !loc || loc.locked) return;
            this.travelBusy = true;
            try {
                const data = await Game.post('/locations/travel', { location_id: loc.id, type: 'walk' }, 0);
                if (data._blocked) return;
                if (data.ok) {
                    Game.toast(data.message || 'Ты прибыл в новую локацию!', 'success');
                    setTimeout(() => { window.location.href = '/walk'; }, 700);
                } else {
                    Game.toast(data.message || 'Ошибка при перемещении', 'error');
                }
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally {
                this.travelBusy = false;
            }
        },
        /** Приёмник состояния сцены (шаг, спринт, зелье, смена локации). */
        applySceneState(state) {
            if (!state) return;
            this.energy = Number(state.energy ?? this.energy);
            this.gold = Math.floor(Number(state.gold ?? this.gold) || 0);
            this.scene.hp = Number(state.hp ?? this.scene.hp) || 0;
            this.scene.maxHp = Number(state.max_hp ?? this.scene.maxHp) || this.scene.maxHp;
            this.scene.maxEnergy = Number(state.max_energy ?? this.scene.maxEnergy) || this.scene.maxEnergy;
            this.scene.xp = Number(state.xp ?? this.scene.xp) || 0;
            this.scene.xpNeeded = Number(state.xp_needed ?? this.scene.xpNeeded) || this.scene.xpNeeded;
            this.scene.level = Number(state.level ?? this.scene.level) || this.scene.level;
            if (state.username_style !== undefined) this.scene.style = state.username_style || '';
            if (state.username_class !== undefined) this.scene.class = state.username_class || '';
            if (state.profile_avatar) this.scene.avatar = state.profile_avatar;
            if (state.profile_bg) this.scene.bg = state.profile_bg;
            Game.updateState(state);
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
                if (data.state) this.applySceneState(data.state);
                // Возвращаясь из боя («Пропустить») или после залежи, клиент снова
                // попадает сюда — текст выводится ТОЛЬКО через typeText(), поэтому
                // никакая новая/возвращённая фраза не «выстреливает» разом.
                this.event = data;
                if (!this.event.message) this.event.message = '';
                this.$nextTick(() => this.animateEvent());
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
                this.applySceneState(state);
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
