<?php if (!session()->get('user_id')) { return; } // только авторизованным ?>
<!-- ===== Глобальный виджет чата (Alpine: public/js/chat_widget.js → chatWidget) ===== -->
<div x-data="chatWidget()" x-cloak @keydown.escape.window="closeOverlays()" class="fixed bottom-4 right-4 z-40 flex flex-col items-end gap-2">

    <!-- Окно чата: кнопка «Показать/Скрыть чат» всегда под окном, верх не обрезается -->
    <div x-show="open" x-transition.origin.bottom.right
        class="relative flex h-[32rem] max-h-[calc(100vh-6rem)] w-[23rem] max-w-[calc(100vw-2rem)] flex-col overflow-hidden rounded-2xl border border-neutral-800 bg-neutral-950/95 shadow-2xl backdrop-blur-md">

        <!-- Шапка + каналы (закреплена) -->
        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-neutral-800/80 px-3 py-2">
            <div class="flex items-center gap-1">
                <button type="button" @click="setChannel('global')"
                    :class="channel === 'global' ? 'bg-[#f8b896] text-neutral-900' : 'text-neutral-400 hover:text-white'"
                    class="rounded-md px-2.5 py-1 text-xs font-semibold transition-colors">Общий</button>
                <button type="button" @click="setChannel('trade')"
                    :class="channel === 'trade' ? 'bg-[#f8b896] text-neutral-900' : 'text-neutral-400 hover:text-white'"
                    class="rounded-md px-2.5 py-1 text-xs font-semibold transition-colors">Торговля</button>
                <button type="button" @click="setChannel('support')"
                    :class="channel === 'support' ? 'bg-[#f8b896] text-neutral-900' : 'text-neutral-400 hover:text-white'"
                    class="rounded-md px-2.5 py-1 text-xs font-semibold transition-colors">Помощь</button>
                <button type="button" @click="setChannel('guild')"
                    class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-neutral-600 transition-colors hover:text-neutral-400"
                    title="Доступно после вступления в гильдию">
                    <svg class="h-3 w-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="11" width="16" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                    Гильдия
                </button>
            </div>
            <button type="button" @click="open=false" class="rounded-md p-1 text-neutral-500 transition-colors hover:bg-neutral-800 hover:text-white" title="Свернуть">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 9 6 6 6-6"/></svg>
            </button>
        </div>

        <!-- Лента сообщений — единственная прокручиваемая область -->
        <div id="chat-messages-scroll" class="no-scrollbar min-h-0 flex-1 space-y-2 overflow-y-auto px-2.5 py-2.5">
            <template x-if="visibleMessages().length === 0">
                <p class="mt-10 text-center text-xs text-neutral-500">Пока тихо. Напишите первым в канал «<span x-text="channelLabel()"></span>».</p>
            </template>
            <template x-for="m in visibleMessages()" :key="m.id">
                <div class="flex gap-2 rounded-xl border border-neutral-800/80 bg-neutral-900/90 p-2.5">
                    <img :src="asset(m.profile_avatar)"
                        class="mt-0.5 h-8 w-8 shrink-0 cursor-pointer rounded-full border border-neutral-700 object-cover"
                        style="image-rendering: pixelated;" alt="" @click="openPlayer(m.character_id)">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5">
                            <span class="cursor-pointer truncate text-xs font-bold" :class="m.name_class || 'text-neutral-200'" :style="m.name_style" x-text="m.character_name" @click="openPlayer(m.character_id)"></span>
                            <span class="text-[10px] text-neutral-500" x-text="formatTime(m.created_at)"></span>
                            <button type="button" @click.stop="openMessageMenu(m)"
                                class="ml-auto shrink-0 rounded px-1.5 py-0.5 text-xs leading-none text-neutral-500 transition-colors hover:bg-neutral-800 hover:text-white" title="Действия">⋮</button>
                        </div>
                        <div class="mt-0.5 break-words text-[13px] leading-snug text-neutral-300">
                            <template x-for="(seg, si) in m.segments" :key="si">
                                <span>
                                    <template x-if="seg.type === 'text'">
                                        <span x-text="seg.value"></span>
                                    </template>
                                    <template x-if="seg.type === 'mention'">
                                        <span class="font-semibold text-sky-400" x-text="seg.value"></span>
                                    </template>
                                    <template x-if="seg.type === 'item'">
                                        <span class="whitespace-nowrap">
                                            <img :src="asset(seg.item.icon)" class="mr-1 inline-block h-5 w-5 object-contain align-text-bottom" style="image-rendering: pixelated;" alt="">
                                            <button type="button" @click.stop="openItem(seg.id)"
                                                class="border-b border-dotted font-semibold hover:opacity-80"
                                                :style="{ color: seg.item.hex, borderColor: seg.item.hex + '99' }"
                                                x-text="seg.item.name"></button>
                                        </span>
                                    </template>
                                </span>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Поповер выбора предмета (закреплён над формой) -->
        <div x-show="itemPickerOpen" x-transition class="shrink-0 border-t border-neutral-800/80 bg-neutral-950/98 p-2">
            <input type="text" x-model="itemSearch" placeholder="Поиск предмета…"
                class="mb-2 w-full rounded-lg border border-neutral-800 bg-neutral-900 px-2.5 py-1.5 text-xs text-neutral-200 placeholder-neutral-500 focus:border-neutral-600 focus:outline-none">
            <p x-show="itemsLoading" class="px-1 py-2 text-center text-[11px] text-neutral-500">Загрузка…</p>
            <div class="no-scrollbar max-h-40 space-y-0.5 overflow-y-auto">
                <template x-for="it in filteredMyItems()" :key="it.id">
                    <button type="button" @click="insertItemTag(it.id)"
                        class="flex w-full items-center gap-2 rounded-lg border border-transparent px-2 py-1.5 text-left transition-colors hover:border-neutral-700 hover:bg-neutral-900">
                        <img :src="asset(it.icon)" class="h-5 w-5 shrink-0 object-contain" style="image-rendering: pixelated;" alt="">
                        <span class="min-w-0 flex-1 truncate text-xs font-medium" :style="{ color: it.hex }" x-text="it.name"></span>
                        <span x-show="it.equipped" class="rounded bg-emerald-900/60 px-1 text-[9px] font-bold uppercase text-emerald-300">Надет</span>
                        <span class="text-[10px] text-neutral-500" x-text="it.qty + '×'"></span>
                    </button>
                </template>
                <p x-show="!itemsLoading && filteredMyItems().length === 0" class="px-1 py-3 text-center text-[11px] text-neutral-500">Предметы не найдены.</p>
            </div>
        </div>

        <!-- Меню «⋮» панели: канал + быстрые смайлы (закреплено над формой) -->
        <div x-show="menuOpen" x-transition class="shrink-0 border-t border-neutral-800/80 bg-neutral-950/98 p-2">
            <p class="mb-1.5 px-1 text-[10px] uppercase tracking-wide text-neutral-500">Подключено к: <span class="text-neutral-300" x-text="channelLabel()"></span></p>
            <div class="flex flex-wrap gap-1">
                <template x-for="e in ['😀','😂','👍','🔥','⚔️','🪙','💎','😢','😎','🤝']" :key="e">
                    <button type="button" @click="insertEmoji(e)" class="rounded-md px-1.5 py-0.5 text-base transition-colors hover:bg-neutral-800" x-text="e"></button>
                </template>
            </div>
        </div>

        <!-- Панель ввода (закреплена снизу) -->
        <form @submit.prevent="send()" class="flex shrink-0 items-end gap-1.5 border-t border-neutral-800/80 p-2">
            <button type="button" @click="toggleItemPicker()" :class="itemPickerOpen ? 'border-[#f8b896] text-[#f8b896]' : 'border-neutral-700 text-neutral-400'"
                class="mb-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border transition-colors hover:text-white" title="Вставить предмет">
                <img src="/img/misc/bag.png" class="h-4 w-4 object-contain" alt="">
            </button>
            <button type="button" @click="menuOpen=!menuOpen; itemPickerOpen=false"
                class="mb-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-neutral-700 text-neutral-400 transition-colors hover:text-white" title="Меню">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>
            </button>
            <input id="chat-input-field" type="text" x-model="inputText" maxlength="280" autocomplete="off"
                placeholder="Сообщение…" @keydown.enter.prevent="send()"
                class="mb-0.5 min-w-0 flex-1 rounded-lg border border-neutral-800 bg-neutral-900 px-2.5 py-1.5 text-xs text-neutral-200 placeholder-neutral-500 focus:border-neutral-600 focus:outline-none">
            <button type="submit" :disabled="sending || !inputText.trim()"
                class="mb-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#f8b896] text-neutral-900 transition-colors hover:bg-[#f5a67c] disabled:cursor-not-allowed disabled:opacity-40" title="Отправить">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
            </button>
        </form>

        <!-- Внутренние модалки поверх окна чата -->
        <?= view('layouts/_chat_item_modal') ?>
        <?= view('layouts/_chat_player_modal') ?>
    </div>

    <!-- Плавающая кнопка «Показать чат» / «Скрыть чат» (всегда внизу под окном) -->
    <button type="button" @click="toggle()"
        class="inline-flex items-center gap-2 rounded-full border border-neutral-700 bg-neutral-900/95 px-4 py-2.5 text-sm font-semibold text-neutral-100 shadow-2xl backdrop-blur-md transition-colors hover:border-neutral-500 hover:bg-neutral-800"
        :aria-expanded="open" title="Игровой чат">
        <img src="/img/misc/bag.png" class="h-4 w-4 object-contain" alt="">
        <span x-text="open ? 'Скрыть чат' : 'Показать чат'"></span>
        <span x-show="unreadCount > 0" class="ml-0.5 inline-flex min-w-[1.25rem] items-center justify-center rounded-full bg-rose-500 px-1.5 py-0.5 text-[11px] font-bold leading-none text-white" x-text="unreadCount"></span>
    </button>
</div>
<script src="<?= base_url('js/chat_widget.js') ?>"></script>

