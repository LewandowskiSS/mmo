<!-- ===== Карточка игрока и сообщения поверх чата ===== -->
<div x-show="playerModalOpen" x-transition class="absolute inset-2 z-30 flex flex-col justify-between rounded-xl border border-neutral-800 bg-neutral-950/98 p-4 shadow-2xl overflow-y-auto"
     @keydown.escape.window="closePlayerModal()"
     x-cloak>

    <template x-if="!playerLoading && playerModal.id">
        <!-- Шапка-баннер: фон профиля + аватар + ник -->
        <div class="relative h-24 rounded-lg border border-neutral-800 overflow-hidden mb-2">
            <img :src="playerModal.bg" class="w-full h-full object-cover" alt="">
            <div class="absolute inset-0 bg-black/40"></div>
        </div>
        <div class="flex items-center gap-3">
            <img :src="playerModal.avatar"
                class="h-12 w-12 shrink-0 rounded-full border-2 border-neutral-700 object-cover"
                style="image-rendering: pixelated;" alt="">
            <div class="min-w-0 flex-1">
                <div class="flex items-baseline gap-1.5">
                    <h3 class="text-lg font-bold truncate" :class="playerModal.name_class || 'text-neutral-200'" :style="playerModal.name_style" x-text="playerModal.name"></h3>
                    <span class="text-xs font-mono text-neutral-500" x-text="'#' + playerModal.tag"></span>
                </div>
                <p class="text-xs text-neutral-500" x-text="'Lv.' + playerModal.level"></p>
            </div>
        </div>

        <!-- Секция «Игрок» -->
        <p class="text-[10px] uppercase tracking-wider text-neutral-500 mb-1.5">Игрок</p>
        <div class="space-y-1">
            <button type="button" @click="openProfile(); closePlayerModal()"
                class="w-full text-left rounded-lg border border-neutral-700 bg-neutral-900/60 px-2.5 py-2 text-sm text-neutral-300 hover:bg-neutral-800 transition-colors">Открыть профиль</button>
            <button type="button" @click="mentionUser(playerModal.name); closePlayerModal()"
                class="w-full text-left rounded-lg border border-neutral-700 bg-neutral-900/60 px-2.5 py-2 text-sm text-neutral-300 hover:bg-neutral-800 transition-colors">Упомянуть в чате</button>
            <button type="button" class="w-full text-left rounded-lg border border-neutral-700 bg-neutral-900/60 px-2.5 py-2 text-sm text-neutral-500 hover:bg-neutral-800 transition-colors cursor-not-allowed" title="Скоро">Личные сообщения</button>
            <button type="button" @click="toggleBlockPlayer(playerModal.id)"
                class="w-full text-left rounded-lg border border-neutral-700 bg-neutral-900/60 px-2.5 py-2 text-sm text-neutral-300 hover:bg-neutral-800 transition-colors"
                :class="{ 'border-neutral-800 bg-neutral-800': blockedIds.indexOf(playerModal.id) >= 0 }"
                x-text="blockedIds.indexOf(playerModal.id) >= 0 ? 'Разблокировать' : 'В чёрный список'"></button>
        </div>

        <!-- Секция «Сообщение» -->
        <p class="text-[10px] uppercase tracking-wider text-neutral-500 mt-3 mb-1.5">Сообщение</p>
        <div class="space-y-1">
            <button type="button" @click="reportPlayerMessage(); closePlayerModal()"
                class="w-full text-left rounded-lg border border-neutral-700 bg-neutral-900/60 px-2.5 py-2 text-sm text-neutral-300 hover:bg-neutral-800 transition-colors">Пожаловаться</button>
            <button type="button" @click="deletePlayerMessage(); closePlayerModal()"
                class="w-full text-left rounded-lg border border-neutral-700 bg-neutral-900/60 px-2.5 py-2 text-sm text-neutral-300 hover:bg-neutral-800 transition-colors"
                :disabled="!playerCanDelete()">Удалить сообщение</button>
        </div>

        <button type="button" @click="closePlayerModal()"
            class="mt-3 text-center rounded-lg border border-neutral-700 px-3 py-2 text-sm font-semibold text-neutral-300 hover:bg-neutral-800 transition-colors">Закрыть</button>
    </template>

    <template x-if="playerLoading">
        <div class="flex flex-col items-center justify-center h-full">
            <svg class="animate-spin h-8 w-8 text-[#f8b896]" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-dasharray="31.4 31.4" stroke-linecap="round"/></svg>
            <p class="mt-2 text-[12px] text-neutral-500">Загрузка…</p>
        </div>
    </template>
</div>
