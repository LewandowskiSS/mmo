<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<script>
    window.__COLL_SEED__ =
    <?= json_encode($seed, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= base_url('js/collections.js') ?>"></script>
<style>[x-cloak]{display:none !important;}</style>

<div x-data="collectionsPage(window.__COLL_SEED__ || {})" class="space-y-4">

    <!-- Вкладки категорий: Аватары → Предметы → Фоны -->
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5">
            <template x-for="key in tabKeys" :key="key">
                <button type="button" @click="switchTab(key)"
                    :class="tab === key ? 'bg-neutral-800 text-white' : 'text-neutral-400 hover:text-white'"
                    class="inline-flex items-center gap-2 rounded-md px-3.5 py-2 text-sm font-medium transition-colors">
                    <span x-text="tabLabel(key)"></span>
                    <span class="rounded-full bg-neutral-900/80 px-1.5 py-0.5 text-[11px] font-semibold text-neutral-400"
                        x-text="tabCounter(key)"></span>
                </button>
            </template>
        </div>
        <?php if (! $isOwn): ?>
        <a href="/collections" class="inline-flex items-center gap-1.5 rounded-md border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-xs font-semibold text-neutral-200 transition-colors hover:bg-neutral-700 hover:text-white">Моя коллекция</a>
        <?php endif; ?>
    </div>

    <!-- Плашка 1: Всего -->
    <div class="bg-neutral-900/90 border border-neutral-800 rounded-lg px-4 py-3 flex items-center justify-between">
        <div class="flex min-w-0 items-center gap-2.5">
            <img src="/img/misc/chest.png" class="h-6 w-6 shrink-0 object-contain" alt="">
            <span class="text-sm font-semibold text-neutral-200">Всего</span>
        </div>
        <span class="text-sm font-bold tabular-nums text-neutral-100">
            <span x-text="totalOwned"></span> / <span class="text-neutral-400" x-text="totalAll"></span>
        </span>
    </div>

    <!-- Плашка 2: Прогресс сундука -->
    <div class="space-y-1.5">
        <p class="px-1 text-xs font-semibold uppercase tracking-wider text-neutral-400">Прогресс сундука</p>
        <div class="bg-neutral-900/90 border border-neutral-800 rounded-lg p-4">
            <div class="flex items-start gap-3">
                <img src="/img/misc/chest.png" class="h-8 w-8 shrink-0 object-contain" alt="">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between text-sm font-semibold tabular-nums text-neutral-200">
                        <span x-text="chestInStep + ' / ' + chestStep"></span>
                        <span class="text-emerald-400" x-text="chestPercent + '%'"></span>
                    </div>
                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-neutral-800">
                        <div class="h-full rounded-full bg-emerald-500 transition-all duration-300"
                            :style="'width:' + Math.min(100, Math.max(0, chestPercent)) + '%'"></div>
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-center gap-2">
                        <button type="button" @click="openChest()" :disabled="chestBusy"
                            class="rounded-md border border-neutral-700 bg-neutral-800 px-3 py-1.5 text-xs font-medium text-neutral-200 transition-colors hover:bg-neutral-700 disabled:opacity-60">
                            Посмотреть сундук
                        </button>
                        <span x-show="chestClaimable" x-cloak class="text-xs font-semibold text-emerald-400">Сундук готов!</span>
                        <span x-show="!chestClaimable" x-cloak class="text-xs text-neutral-500" x-text="'До следующего: ' + chestToNext"></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Панель фильтров: для предметов — поиск + фильтр, для косметики — быстрый выбор -->
    <div class="flex flex-wrap items-center gap-2">
        <div class="relative min-w-[200px] flex-1" x-show="isItemsTab" x-cloak>
            <input type="text" x-model="query" @input.debounce.350ms="reload(1)" placeholder="Название предмета"
                class="w-full rounded-md border border-neutral-800 bg-neutral-900 px-3 py-2 text-sm text-neutral-200 placeholder:text-neutral-500 focus:border-emerald-500 focus:outline-none">
        </div>
        <div class="flex items-center gap-1.5" :class="isItemsTab ? '' : 'ml-auto'">
            <template x-for="opt in [['all','Все'],['owned','Собранные'],['missing','Не собранные']]" :key="opt[0]">
                <button type="button" @click="setFilter(opt[0])"
                    :class="filter === opt[0] ? 'border-neutral-700 bg-neutral-800 text-white' : 'border-neutral-800 bg-neutral-900 text-neutral-400 hover:text-white'"
                    class="rounded-md border px-3 py-2 text-xs font-medium transition-colors" x-text="opt[1]"></button>
            </template>
        </div>
    </div>

    <!-- Сетка карточек коллекции: 8 колонок на десктопе -->
    <div class="relative" @click.outside="closeMenu()">
        <template x-if="!cards.length">
            <div class="rounded-lg border border-neutral-800 bg-neutral-900/60 p-8 text-center text-sm text-neutral-400">
                Ничего не найдено.
                <button type="button" @click="resetFilters()" class="ml-1 font-semibold text-emerald-400 hover:text-emerald-300">Сбросить фильтры</button>
            </div>
        </template>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8">
            <template x-for="card in cards" :key="card.entity_type + ':' + card.entity_id">
                <div class="relative rounded-lg border bg-neutral-900 transition-colors"
                    :style="openMenuId === menuKey(card) ? 'z-index:40;' : 'z-index:10;'"
                    :class="card.owned ? 'border-emerald-500' : 'border-neutral-800'">

                    <!-- ФОН: прямоугольное превью во всю ширину -->
                    <template x-if="card.type === 'background'">
                        <div class="relative h-20 w-full overflow-hidden rounded-t-lg">
                            <img :src="card.icon" class="h-20 w-full object-cover" alt="">
                            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/40 to-transparent"></div>
                        </div>
                    </template>
                    <template x-if="card.type === 'background'">
                        <div class="absolute right-1 top-1 z-20">
                            <button type="button" @click.stop="toggleMenu(card)"
                                class="h-6 w-6 rounded-md border border-neutral-700 bg-black/70 text-xs font-bold leading-none text-neutral-300 hover:bg-neutral-800 hover:text-white"
                                aria-label="Меню">•••</button>
                            <div x-show="openMenuId === menuKey(card)" x-cloak
                                class="absolute right-0 top-full z-50 mt-1 w-48 rounded-lg border border-neutral-700 bg-neutral-900 py-1 shadow-xl">
                                <button type="button" @click.stop="openDetails(card)"
                                    class="block w-full px-3 py-2 text-left text-sm text-neutral-200 hover:bg-neutral-800 hover:text-white">Осмотреть</button>
                                <button type="button" x-show="isOwn && card.owned" @click.stop="applyCosmetic(card)"
                                    class="block w-full px-3 py-2 text-left text-sm text-neutral-200 hover:bg-neutral-800 hover:text-white">Установить как фон</button>
                            </div>
                        </div>
                    </template>

                    <!-- АВАТАР / ПРЕДМЕТ: квадратная карточка со спрайтом -->
                    <template x-if="card.type !== 'background'">
                        <div class="flex aspect-square w-full flex-col items-center justify-between p-3">
                            <div class="absolute right-1.5 top-1.5 z-20">
                                <button type="button" @click.stop="toggleMenu(card)"
                                    class="h-6 w-6 rounded-md border border-neutral-700 bg-neutral-800/90 text-xs font-bold leading-none text-neutral-300 hover:bg-neutral-700 hover:text-white"
                                    aria-label="Меню">•••</button>
                                <div x-show="openMenuId === menuKey(card)" x-cloak
                                    class="absolute right-0 top-full z-50 mt-1 w-48 rounded-lg border border-neutral-700 bg-neutral-900 py-1 shadow-xl">
                                    <button type="button" @click.stop="openDetails(card)"
                                        class="block w-full px-3 py-2 text-left text-sm text-neutral-200 hover:bg-neutral-800 hover:text-white">Осмотреть</button>
                                    <button type="button" x-show="isOwn && card.owned && card.is_cosmetic && card.type === 'avatar'"
                                        @click.stop="applyCosmetic(card)"
                                        class="block w-full px-3 py-2 text-left text-sm text-neutral-200 hover:bg-neutral-800 hover:text-white">Установить как аватар</button>
                                    <a x-show="!card.is_cosmetic" :href="card.url"
                                        class="block w-full px-3 py-2 text-left text-sm text-neutral-200 hover:bg-neutral-800 hover:text-white">Страница предмета</a>
                                </div>
                            </div>
                            <div class="flex w-full flex-1 items-center justify-center pt-3">
                                <img :src="card.icon" class="h-full max-h-[3.5rem] w-full max-w-[3.5rem] object-contain"
                                    :style="card.type === 'avatar' ? 'image-rendering: pixelated;' : ''"
                                    :class="card.owned ? '' : 'opacity-60 grayscale'" alt="">
                            </div>
                            <p class="mt-1 w-full truncate text-center text-[11px] font-medium" :class="card.rarity_class" x-text="card.name"></p>
                            <div x-show="card.active" x-cloak class="absolute bottom-1 left-1 h-2 w-2 rounded-full bg-emerald-500"></div>
                        </div>
                    </template>

                    <!-- Подпись карточки фона -->
                    <p x-show="card.type === 'background'" x-cloak
                        class="truncate px-2 py-1.5 text-[11px] font-medium" :class="card.rarity_class" x-text="card.name"></p>
                </div>
            </template>
        </div>
    </div>

    <!-- Пагинация (вкладка «Предметы») -->
    <div x-show="(data.total_pages || 1) > 1" x-cloak class="flex items-center justify-center gap-3">
        <button type="button" @click="reload((data.page || 1) - 1)" :disabled="(data.page || 1) <= 1 || loading"
            class="rounded-md border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 disabled:opacity-40">← Назад</button>
        <span class="text-xs tabular-nums text-neutral-400" x-text="(data.page || 1) + ' / ' + (data.total_pages || 1)"></span>
        <button type="button" @click="reload((data.page || 1) + 1)" :disabled="(data.page || 1) >= (data.total_pages || 1) || loading"
            class="rounded-md border border-neutral-700 bg-neutral-800/80 px-3 py-2 text-sm font-semibold text-neutral-200 disabled:opacity-40">Вперёд →</button>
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
                <h3 class="text-lg font-bold text-neutral-100">Сундук</h3>
                <button type="button" @click="chestModalOpen = false" class="w-8 h-8 rounded-lg bg-neutral-900 hover:bg-neutral-800 border border-neutral-800 text-neutral-300" aria-label="Закрыть">×</button>
            </div>
            <div class="px-5 py-4 space-y-3">
                <div class="flex flex-col items-center text-center">
                    <img src="/img/misc/chest.png" class="h-16 w-16 object-contain shrink-0" alt="">
                    <p class="mt-1 text-xs text-neutral-400 tabular-nums">
                        Прогресс: <span x-text="chestInStep"></span> / <span x-text="chestStep"></span>
                        <span x-show="!chestClaimable" x-cloak> · осталось <span x-text="chestToNext"></span></span>
                    </p>
                </div>

                <template x-if="!chestClaimable">
                    <div class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2.5 text-sm text-amber-200">
                        Вы ещё не выполнили требования для открытия этого сундука. Соберите ещё
                        <span class="font-bold" x-text="chestToNext"></span>
                        уникальных позиций.
                    </div>
                </template>

                <div class="rounded-xl border border-neutral-800 bg-neutral-900/60 p-3">
                    <p class="text-xs uppercase tracking-wider text-neutral-500 mb-2">Открытие этого сундука принесёт вам:</p>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between text-sm text-neutral-200">
                            <span class="flex items-center gap-2"><img src="/img/misc/emerald.png" class="w-5 h-5 object-contain" alt=""> Изумруды</span>
                            <span class="font-bold tabular-nums" x-text="'× ' + chestReward.diamonds"></span>
                        </div>
                        <div class="flex items-center justify-between text-sm text-neutral-200">
                            <span class="flex items-center gap-2"><img src="/img/misc/coin.png" class="w-5 h-5 object-contain" alt=""> Золото</span>
                            <span class="font-bold tabular-nums" x-text="'× ' + chestReward.gold"></span>
                        </div>
                        <div class="flex items-center justify-between text-sm text-neutral-200">
                            <span class="flex items-center gap-2">
                                <img src="/img/keys/bronze.png" class="w-5 h-5 object-contain" alt="">
                                <img src="/img/keys/silver.png" class="w-5 h-5 object-contain" alt="">
                                <img src="/img/keys/gold.png" class="w-5 h-5 object-contain" alt="">
                                Случайный ключ
                            </span>
                            <span class="font-bold tabular-nums">× 1</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex justify-center gap-2 px-5 py-3 border-t border-neutral-800">
                <?php if ($isOwn): ?>
                <button type="button" x-show="chestClaimable" x-cloak @click="claimFromModal()" :disabled="chestBusy"
                    class="inline-flex items-center gap-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-60 px-4 py-2 text-sm font-semibold text-white transition-colors">
                    <span x-show="chestBusy" x-cloak class="inline-block w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                    Открыть сундук
                </button>
                <?php endif; ?>
                <button type="button" @click="chestModalOpen = false"
                    class="rounded-lg border border-neutral-700 bg-neutral-900 px-4 py-2 text-sm font-semibold text-neutral-300 hover:bg-neutral-800">Закрыть</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
