<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<script>
    window.__COLL_SEED__ =
    <?= json_encode($seed, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= base_url('js/collections.js') ?>"></script>
<style>[x-cloak]{display:none !important;}</style>

<div x-data="collectionsPage(window.__COLL_SEED__ || {})" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-slate-400 mb-1">
                <a href="/" class="hover:text-white">Главная</a> /
                <?php if (! $isOwn): ?><a href="/view/<?= (int) $target->id ?>" class="hover:text-white"><?= esc($target->name) ?></a> /<?php endif; ?>
                Коллекции
            </p>
            <h1 class="text-2xl font-bold flex items-center gap-2">
                <img src="/img/misc/chest.png" class="h-7 w-7 shrink-0 object-contain" alt="">
                Коллекции<?= $isOwn ? '' : ' · ' . esc($target->name) ?>
            </h1>
            <p class="mt-1 text-sm text-slate-400">
                <?= $isOwn ? 'Собирайте предметы, фоны и аватары — за каждые 30 уникальных открытий вас ждёт сундук.' : 'Публичный прогресс коллекции персонажа.' ?>
            </p>
        </div>
        <div class="flex items-center gap-2">
            <?php if (! $isOwn): ?>
                <a href="/collections" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">Моя коллекция</a>
            <?php endif; ?>
            <a href="/user/character" class="inline-flex items-center gap-1.5 rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">Настроить профиль</a>
        </div>
    </div>

    <!-- Вкладки категорий -->
    <div class="flex flex-wrap gap-2">
        <template x-for="key in ['items','backgrounds','avatars']" :key="key">
            <button type="button" @click="switchTab(key)"
                :class="tab === key ? 'bg-[#f8b896] text-neutral-900 border-[#f8b896]' : 'bg-neutral-900 text-slate-300 border-neutral-800 hover:border-neutral-600 hover:text-white'"
                class="inline-flex items-center gap-2 rounded-lg border px-4 py-2 text-sm font-semibold transition-colors">
                <span x-text="data.tabs[key] ? data.tabs[key].label : ''"></span>
                <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full"
                    :class="tab === key ? 'bg-neutral-900/15 text-neutral-900' : 'bg-neutral-800 text-slate-400'"
                    x-text="data.tabs[key] ? data.tabs[key].owned + '/' + data.tabs[key].total : ''"></span>
            </button>
        </template>
    </div>

    <!-- Статистика и прогресс сундука -->
    <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-2xl border border-neutral-700 bg-[#141414] p-5">
            <p class="text-xs uppercase tracking-wider text-slate-500">Всего</p>
            <p class="mt-2 text-3xl font-bold text-slate-100" x-text="data.total ? data.total.owned + ' / ' + data.total.total : '0 / 0'"></p>
            <div class="mt-3 h-2 rounded-full bg-slate-700 overflow-hidden">
                <div class="h-full rounded-full bg-emerald-500 transition-all duration-300" :style="'width:' + (data.total ? data.total.percent : 0) + '%'"></div>
            </div>
            <p class="mt-2 text-xs text-slate-400" x-text="'Заполнено ' + (data.total ? data.total.percent : 0) + '%'"></p>
        </div>

        <div class="rounded-2xl border border-emerald-800/50 bg-gradient-to-b from-neutral-900 to-[#141414] p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <p class="text-xs uppercase tracking-wider text-emerald-500">Прогресс сундука</p>
                    <p class="mt-2 text-3xl font-bold text-emerald-300"
                        x-text="data.chest ? data.chest.in_step + ' / ' + data.chest.step : '0 / 30'"></p>
                </div>
                <img src="/img/misc/chest.png" class="h-12 w-12 object-contain shrink-0" alt="">
            </div>
            <div class="mt-3 h-2 rounded-full bg-slate-700 overflow-hidden">
                <div class="h-full rounded-full bg-emerald-500 transition-all duration-300" :style="'width:' + (data.chest ? data.chest.percent : 0) + '%'"></div>
            </div>
            <p class="mt-2 text-xs text-slate-400" x-text="data.chest && data.chest.claimable
                ? 'Сундук готов к открытию!'
                : ('До следующего сундука: ' + (data.chest ? data.chest.to_next : 30) + ' новых позиций')"></p>

            <?php if ($isOwn): ?>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button type="button" @click="chestAction()"
                    :disabled="chestBusy"
                    :class="data.chest && data.chest.claimable
                        ? 'bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900'
                        : 'bg-neutral-800 text-neutral-200 border border-neutral-700 hover:bg-neutral-700'"
                    class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors disabled:opacity-60">
                    <span x-show="chestBusy" x-cloak class="inline-block w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin"></span>
                    <span x-text="data.chest && data.chest.claimable ? 'Открыть сундук' : 'Посмотреть сундук'"></span>
                </button>
                <span class="text-xs text-neutral-500" x-show="chestCount > 0" x-text="'Получено сундуков: ' + chestCount"></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Поиск и фильтры -->
    <div class="flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[220px]">
            <input type="text" x-model="query" @input.debounce.350ms="reload(1)" placeholder="Поиск по названию…"
                class="w-full rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-sm text-slate-200 placeholder:text-slate-500 focus:border-[#f8b896] focus:outline-none">
        </div>
        <div class="flex gap-1.5">
            <template x-for="opt in [['all','Все'],['owned','Собранные'],['missing','Не собранные']]" :key="opt[0]">
                <button type="button" @click="setFilter(opt[0])"
                    :class="filter === opt[0] ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-neutral-900 text-slate-300 border-neutral-800 hover:border-neutral-600'"
                    class="rounded-lg border px-3 py-2 text-xs font-semibold transition-colors" x-text="opt[1]"></button>
            </template>
        </div>
    </div>

    <!-- Сетка карточек коллекции -->
    <div class="relative" @click.outside="menuOpen = null">
        <template x-if="!cards.length">
            <div class="rounded-xl border border-neutral-800 bg-[#141414] p-8 text-center text-sm text-slate-400">
                Ничего не найдено. Попробуйте изменить поиск или фильтр.
            </div>
        </template>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
            <template x-for="card in cards" :key="card.entity_type + ':' + card.entity_id">
                <div class="relative rounded-xl border bg-[#141414] p-3 transition-all duration-200"
                    :class="card.owned ? 'border-emerald-500/70' : 'border-neutral-800 opacity-55 grayscale'">
                    <button type="button" @click.stop="toggleMenu(card)"
                        class="absolute top-1.5 right-1.5 z-20 w-7 h-7 rounded-lg bg-neutral-900/90 border border-neutral-700 text-neutral-300 hover:text-white hover:bg-neutral-800 text-sm font-bold leading-none"
                        aria-label="Меню">•••</button>

                    <div class="relative flex items-center justify-center h-24 mb-2 rounded-lg overflow-hidden"
                        :style="card.is_cosmetic && card.type === 'background'
                            ? 'background-image: linear-gradient(to top, rgba(0,0,0,0.55), rgba(0,0,0,0.1)), url(' + card.icon + '); background-size: cover; background-position: center;'
                            : 'background:#171717;'">
                        <img :src="card.icon" class="object-contain"
                            :class="card.type === 'avatar' ? 'h-20 w-20' : (card.type === 'background' ? 'h-24 w-24 opacity-0' : 'h-16 w-16')"
                            :style="card.type === 'avatar' ? 'image-rendering: pixelated;' : ''" alt="">
                    </div>

                    <p class="truncate text-sm font-semibold" :class="card.rarity_class" x-text="card.name"></p>
                    <p class="mt-0.5 truncate text-[11px] text-slate-500"
                        x-text="(card.owned ? '✓ ' : '') + card.rarity_name + (card.is_cosmetic ? '' : ' · Ур. ' + card.level)"></p>

                    <div x-show="card.active" x-cloak class="mt-1 inline-flex items-center rounded-full bg-emerald-600/20 border border-emerald-600/50 px-2 py-0.5 text-[10px] font-bold text-emerald-300">Установлено</div>

                    <div x-show="menuOpen === card.entity_type + ':' + card.entity_id" x-cloak
                        class="absolute right-1.5 top-9 z-50 w-52 origin-top-right rounded-xl bg-neutral-900 border border-neutral-700 shadow-2xl overflow-hidden">
                        <button type="button" @click.stop="openDetails(card)"
                            class="w-full text-left px-3 py-2 text-xs text-neutral-200 hover:bg-neutral-800 hover:text-white">Осмотреть</button>
                        <template x-if="isOwn && card.owned && card.is_cosmetic && card.type === 'background'">
                            <button type="button" @click.stop="applyCosmetic(card)"
                                class="w-full text-left px-3 py-2 text-xs text-neutral-200 hover:bg-neutral-800 hover:text-white">Установить как фон</button>
                        </template>
                        <template x-if="isOwn && card.owned && card.is_cosmetic && card.type === 'avatar'">
                            <button type="button" @click.stop="applyCosmetic(card)"
                                class="w-full text-left px-3 py-2 text-xs text-neutral-200 hover:bg-neutral-800 hover:text-white">Установить как аватар</button>
                        </template>
                        <template x-if="!card.is_cosmetic">
                            <a :href="card.url" class="block w-full text-left px-3 py-2 text-xs text-neutral-200 hover:bg-neutral-800 hover:text-white">Инспекция предмета</a>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Пагинация (для вкладки «Предметы») -->
    <div x-show="data.total_pages > 1" x-cloak class="flex items-center justify-center gap-3">
        <button type="button" @click="reload(data.page - 1)" :disabled="data.page <= 1 || loading"
            class="rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 disabled:opacity-40">← Назад</button>
        <span class="text-xs text-slate-400" x-text="data.page + ' / ' + data.total_pages"></span>
        <button type="button" @click="reload(data.page + 1)" :disabled="data.page >= data.total_pages || loading"
            class="rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 disabled:opacity-40">Вперёд →</button>
    </div>

    <!-- Модалка: карточка коллекции (предмет / фон / аватар) -->
    <div x-show="detailOpen" x-cloak x-transition.opacity.duration.150ms
        class="fixed inset-0 z-[120] flex items-center justify-center px-4 py-6 bg-black/70" @click.self="detailOpen = false">
        <div class="w-full max-w-lg max-h-[88vh] flex flex-col rounded-xl bg-[#141414] border border-neutral-800 shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-neutral-800">
                <h3 class="text-lg font-bold text-neutral-100">Осмотр</h3>
                <button type="button" @click="detailOpen = false" class="w-8 h-8 rounded-lg bg-neutral-900 hover:bg-neutral-800 border border-neutral-800 text-neutral-300" aria-label="Закрыть">×</button>
            </div>
            <template x-if="detail">
                <div class="no-scrollbar overflow-y-auto px-5 py-4 space-y-4">
                    <template x-if="detail.is_cosmetic && detail.type === 'background'">
                        <div class="h-36 rounded-xl border border-neutral-800 bg-cover bg-center"
                            :style="'background-image: linear-gradient(to top, rgba(0,0,0,0.6), rgba(0,0,0,0.05)), url(' + detail.icon + ');'"></div>
                    </template>
                    <div class="flex items-center gap-4">
                        <template x-if="!detail.is_cosmetic || detail.type === 'avatar'">
                            <img :src="detail.icon" class="h-16 w-16 object-contain shrink-0" :style="detail.type === 'avatar' ? 'image-rendering: pixelated;' : ''" alt="">
                        </template>
                        <div class="min-w-0">
                            <p class="text-xl font-bold" :class="detail.rarity_class" x-text="detail.name"></p>
                            <p class="mt-0.5 text-xs text-slate-400" x-text="detail.type_name + ' · ' + detail.rarity_name"></p>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                            <p class="text-xs uppercase tracking-wider text-slate-500">В коллекции</p>
                            <p class="mt-1 font-semibold" :class="detail.owned ? 'text-emerald-400' : 'text-slate-400'" x-text="detail.owned ? 'Да' : 'Нет'"></p>
                        </div>
                        <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                            <p class="text-xs uppercase tracking-wider text-slate-500" x-text="detail.is_cosmetic ? 'Ценность' : 'Уровень'"></p>
                            <p class="mt-1 font-semibold text-slate-200" x-text="detail.is_cosmetic ? detail.value : ('Ур. ' + detail.level)"></p>
                        </div>
                        <template x-if="!detail.is_cosmetic">
                            <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                                <p class="text-xs uppercase tracking-wider text-slate-500">Цена NPC</p>
                                <p class="mt-1 font-semibold text-amber-300"><img src="/img/misc/coin.png" class="inline w-4 h-4 align-text-bottom object-contain" alt=""> <span x-text="detail.npc_price"></span></p>
                            </div>
                        </template>
                        <template x-if="!detail.is_cosmetic">
                            <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                                <p class="text-xs uppercase tracking-wider text-slate-500">Сила</p>
                                <p class="mt-1 font-semibold text-slate-200" x-text="'+' + detail.value"></p>
                            </div>
                        </template>
                    </div>
                    <p class="text-sm text-slate-400" x-text="detail.description || 'Описание отсутствует.'"></p>

                    <template x-if="detail.is_cosmetic && previewOpen">
                        <div class="space-y-3">
                            <template x-if="detail.type === 'background'">
                                <div class="h-40 rounded-xl border border-neutral-700 bg-cover bg-center"
                                    :style="'background-image: linear-gradient(to left, rgba(0,0,0,0.1), rgba(0,0,0,0.6)), url(' + detail.icon + ');'">
                                    <div class="h-full flex items-center justify-center">
                                        <div class="rounded-xl bg-black/30 backdrop-blur-md px-4 py-3 flex items-center gap-3">
                                            <img :src="avatarPreview" class="w-10 h-10 rounded-full border-2 border-white/25 object-contain" style="image-rendering: pixelated;" alt="">
                                            <div>
                                                <p class="text-sm font-bold text-white drop-shadow"><?= esc($target->name) ?></p>
                                                <p class="text-[11px] text-white/70">Ур. <?= (int) $target->level ?> · #<?= esc($target->tag ?? '0000') ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <template x-if="detail.type === 'avatar'">
                                <div class="flex justify-center rounded-xl border border-neutral-800 bg-neutral-900/60 py-5">
                                    <img :src="detail.icon" class="w-24 h-24 object-contain" style="image-rendering: pixelated;" alt="">
                                </div>
                            </template>
                            <p class="text-center text-xs text-slate-500">Предпросмотр на профиле</p>
                        </div>
                    </template>
                </div>
            </template>
            <div class="flex flex-wrap items-center justify-end gap-2 px-5 py-3 border-t border-neutral-800">
                <template x-if="detail && detail.is_cosmetic">
                    <button type="button" @click="previewOpen = !previewOpen"
                        class="rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 hover:bg-neutral-700"
                        x-text="previewOpen ? 'Скрыть предпросмотр' : 'Предпросмотр на профиле'"></button>
                </template>
                <template x-if="detail && isOwn && detail.owned && detail.is_cosmetic">
                    <button type="button" @click="applyCosmetic(detail)"
                        class="rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] px-3 py-2 text-sm font-semibold text-neutral-900"
                        x-text="detail.type === 'avatar' ? 'Установить как аватар' : 'Установить как фон'"></button>
                </template>
                <template x-if="detail && !detail.is_cosmetic">
                    <a :href="detail.url" class="rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 hover:bg-neutral-700">Страница предмета</a>
                </template>
                <template x-if="detail && !detail.is_cosmetic">
                    <a :href="'/market/listings?item_id=' + detail.entity_id" class="rounded-lg border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 hover:bg-neutral-700">Найти на рынке</a>
                </template>
                <button type="button" @click="detailOpen = false"
                    class="rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-sm font-semibold text-neutral-300 hover:bg-neutral-800">Закрыть</button>
            </div>
        </div>
    </div>

    <!-- Модалка: сундук прогресса -->
    <div x-show="chestModalOpen" x-cloak x-transition.opacity.duration.150ms
        class="fixed inset-0 z-[120] flex items-center justify-center px-4 py-6 bg-black/70" @click.self="chestModalOpen = false">
        <div class="w-full max-w-md rounded-xl bg-[#141414] border border-neutral-800 shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-neutral-800">
                <h3 class="text-lg font-bold text-neutral-100">Сундук коллекции</h3>
                <button type="button" @click="chestModalOpen = false" class="w-8 h-8 rounded-lg bg-neutral-900 hover:bg-neutral-800 border border-neutral-800 text-neutral-300" aria-label="Закрыть">×</button>
            </div>
            <div class="px-5 py-4 space-y-3">
                <div class="flex items-center gap-3">
                    <img src="/img/misc/chest.png" class="h-14 w-14 object-contain shrink-0" alt="">
                    <div>
                        <p class="text-sm font-semibold text-slate-100">Соберите 30 уникальных позиций категории</p>
                        <p class="text-xs text-slate-400" x-text="data.chest ? ('Прогресс: ' + data.chest.in_step + ' / ' + data.chest.step + ' · осталось ' + data.chest.to_next) : ''"></p>
                    </div>
                </div>
                <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                    <p class="text-xs uppercase tracking-wider text-slate-500 mb-2">Возможные награды</p>
                    <ul class="space-y-1.5 text-sm text-slate-200">
                        <li class="flex items-center gap-2"><img src="/img/misc/coin.png" class="w-4 h-4 object-contain" alt=""> Золото (растёт с каждым сундуком)</li>
                        <li class="flex items-center gap-2"><img src="/img/misc/emerald.png" class="w-4 h-4 object-contain" alt=""> Изумруды</li>
                        <li class="flex items-center gap-2">
                            <img src="/img/keys/bronze.png" class="w-4 h-4 object-contain" alt="">
                            <img src="/img/keys/silver.png" class="w-4 h-4 object-contain" alt="">
                            <img src="/img/keys/gold.png" class="w-4 h-4 object-contain" alt="">
                            Один случайный ключ
                        </li>
                    </ul>
                </div>
            </div>
            <div class="flex justify-end gap-2 px-5 py-3 border-t border-neutral-800">
                <?php if ($isOwn): ?>
                <button type="button" x-show="data.chest && data.chest.claimable" x-cloak
                    @click="chestModalOpen = false; chestAction()"
                    class="rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] px-4 py-2 text-sm font-semibold text-neutral-900">Открыть сундук</button>
                <?php endif; ?>
                <button type="button" @click="chestModalOpen = false"
                    class="rounded-lg border border-neutral-700 bg-neutral-900 px-3 py-2 text-sm font-semibold text-neutral-300 hover:bg-neutral-800">Закрыть</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
