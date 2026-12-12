<!-- ===== Карточка предмета поверх чата ===== -->
<div x-show="itemModalOpen" x-transition class="absolute inset-2 z-30 flex flex-col justify-between rounded-xl border border-neutral-800 bg-neutral-950/98 p-4 shadow-2xl overflow-y-auto"
     @keydown.escape.window="closeItemModal()"
     x-cloak>

    <template x-if="!itemLoading && itemModal.item">
        <!-- Шапка: спрайт + название + копировать тег + редкость -->
        <div class="flex flex-col items-center gap-2 border-b border-neutral-800/60 pb-3">
            <img :src="asset(itemModal.item.icon)"
                class="w-14 h-14 mx-auto object-contain"
                style="image-rendering: pixelated;" alt="">
            <div class="flex items-center gap-2">
                <h3 class="text-lg font-bold" :style="{ color: itemModal.item.hex }" x-text="itemModal.item.name"></h3>
                <button type="button" @click="copyItemTag(itemModal.item.id)"
                    class="rounded px-2 py-0.5 text-[10px] font-semibold text-neutral-300 bg-neutral-800 hover:bg-neutral-700 transition-colors"
                    title="Копировать [item:ID]">Копировать</button>
            </div>
            <p class="text-xs uppercase tracking-wide" :style="{ color: itemModal.item.hex, borderBottomColor: itemModal.item.hex }"
                style="border-bottom: 1px dotted;" x-text="itemModal.item.rarity"></p>
        </div>

        <!-- Характеристики -->
        <div class="flex-1 overflow-y-auto space-y-1.5">
            <template x-if="itemModal.item.stats.length > 0">
                <p class="text-[11px] uppercase tracking-wider text-neutral-500">Характеристики</p>
                <template x-for="s in itemModal.item.stats" :key="s.label">
                    <div class="flex justify-between gap-2 text-[11px] text-neutral-300">
                        <span class="text-neutral-500" x-text="s.label"></span>
                        <span class="font-semibold text-neutral-200" x-text="s.value"></span>
                    </div>
                </template>
            </template>

            <p class="text-[11px] uppercase tracking-wider text-neutral-500 mt-3">Детали</p>
            <div class="grid grid-cols-2 gap-1.5 text-[11px]">
                <div class="flex justify-between gap-2"><span class="text-neutral-500">Тип</span><span class="font-semibold text-neutral-200" x-text="itemModal.item.type_name"></span></div>
                <div class="flex justify-between gap-2"><span class="text-neutral-500">Цена продажи</span><span class="flex items-center gap-1 font-semibold text-neutral-200"><img src="/img/misc/coin.png" class="h-3 w-3" alt=""><span x-text="itemModal.item.price"></span></span></div>
                <div class="flex justify-between gap-2"><span class="text-neutral-500">В коллекции</span><span class="font-semibold" :class="itemModal.item.in_collection ? 'text-emerald-400' : 'text-rose-400'" x-text="itemModal.item.in_collection ? '✓' : '✗'"></span></div>
                <div class="flex justify-between gap-2"><span class="text-neutral-500">Уровень</span><span class="font-semibold text-neutral-200" x-text="itemModal.item.level || '—'"></span></div>
                <div class="flex justify-between gap-2"><span class="text-neutral-500">В обороте</span><span class="font-semibold text-neutral-200" x-text="itemModal.item.in_circulation"></span></div>
                <div class="flex justify-between gap-2"><span class="text-neutral-500">У вас</span><span class="font-semibold text-neutral-200" x-text="itemModal.item.owned_count"></span></div>
            </div>

            <p class="text-[11px] leading-snug text-neutral-400 mt-3" x-text="itemModal.item.desc"></p>
        </div>

        <!-- Кнопки действий -->
        <div class="flex flex-col gap-2 mt-3 border-t border-neutral-800/60 pt-3">
            <a :href="'/market/listings?item_id=' + itemModal.item.id"
                class="text-center rounded-lg bg-neutral-800/50 px-3 py-2 text-sm font-semibold text-neutral-200 hover:bg-neutral-800 transition-colors">Найти на рынке</a>
            <button type="button" @click="closeItemModal()"
                class="text-center rounded-lg border border-neutral-700 px-3 py-2 text-sm font-semibold text-neutral-300 hover:bg-neutral-800 transition-colors">Закрыть</button>
        </div>
    </template>

    <template x-if="itemLoading">
        <div class="flex flex-col items-center justify-center h-full">
            <svg class="animate-spin h-8 w-8 text-[#f8b896]" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-dasharray="31.4 31.4" stroke-linecap="round"/></svg>
            <p class="mt-2 text-[12px] text-neutral-500">Загрузка…</p>
        </div>
    </template>
</div>
