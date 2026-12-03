    <!-- Модалка: распределение очков -->
    <div x-show="allocateOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4 bg-black/70" @click.self="allocateOpen = false">
        <div class="w-full max-w-md rounded-xl bg-neutral-900 border border-neutral-800 shadow-2xl p-5">
            <h3 class="text-lg font-bold text-neutral-100" x-text="'Улучшение ' + (allocateStat === 'attack' ? 'Атаки' : 'Защиты')"></h3>
            <p class="mt-1 text-sm text-neutral-400">
                Доступно <span class="text-blue-400 font-semibold" x-text="statPoints"></span> очков. Укажите, сколько вложить.
            </p>
            <div class="mt-4 flex items-center gap-2">
                <input type="number" min="1" :max="statPoints" x-model.number="allocateAmount"
                    class="flex-1 px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-neutral-100 focus:border-neutral-600 focus:outline-none appearance-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                <button type="button" @click="allocateAmount = statPoints"
                    class="px-3 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-sm font-semibold text-neutral-200">Все</button>
            </div>
            <div class="mt-5 flex items-center justify-end gap-2">
                <button type="button" @click="allocateOpen = false"
                    class="px-4 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-sm font-semibold text-neutral-200">Отмена</button>
                <button type="button" @click="allocate()" :disabled="busy"
                    class="px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold disabled:opacity-50">Добавить очки</button>
            </div>
        </div>
    </div>

    <!-- Модалка: девиз -->
    <div x-show="mottoOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4 bg-black/70" @click.self="mottoOpen = false">
        <div class="w-full max-w-md rounded-xl bg-neutral-900 border border-neutral-800 shadow-2xl p-5">
            <h3 class="text-lg font-bold text-neutral-100">Изменить девиз</h3>
            <p class="mt-1 text-sm text-neutral-400">Девиз отображается в вашем публичном профиле (до 100 символов).</p>
            <input type="text" maxlength="100" x-model="mottoDraft" placeholder="Ваш девиз…"
                class="mt-4 w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-neutral-100 focus:border-neutral-600 focus:outline-none">
            <div class="mt-5 flex items-center justify-end gap-2">
                <button type="button" @click="mottoOpen = false"
                    class="px-4 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-sm font-semibold text-neutral-200">Отмена</button>
                <button type="button" @click="saveMotto()" :disabled="busy"
                    class="px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold disabled:opacity-50">Сохранить</button>
            </div>
        </div>
    </div>

    <!-- Модалка: смена имени -->
    <div x-show="renameOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4 bg-black/70" @click.self="renameOpen = false">
        <div class="w-full max-w-md rounded-xl bg-neutral-900 border border-neutral-800 shadow-2xl p-5">
            <h3 class="text-lg font-bold text-neutral-100">Сменить имя пользователя</h3>
            <p class="mt-1 text-sm text-neutral-400">
                Вы можете сменить имя за 10 <img src="/img/misc/emerald.png" class="inline-block w-4 h-4 align-text-bottom object-contain" alt="изумруды">.
                Введите новое имя и нажмите подтвердить! Разрешены только буквы и цифры (alphanumeric).
            </p>
            <input type="text" maxlength="20" x-model="renameDraft" placeholder="Новое имя"
                class="mt-4 w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-neutral-100 focus:border-neutral-600 focus:outline-none">
            <div class="mt-5 flex items-center justify-end gap-2">
                <button type="button" @click="renameOpen = false"
                    class="px-4 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-sm font-semibold text-neutral-200">Отмена</button>
                <button type="button" @click="rename()" :disabled="busy"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold disabled:opacity-50">
                    Сменить за 10 <img src="/img/misc/emerald.png" class="w-4 h-4 object-contain" alt="изумруды">
                </button>
            </div>
        </div>
    </div>

    <!-- Модалка: смена номера профиля -->
    <div x-show="numberOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4 bg-black/70" @click.self="numberOpen = false">
        <div class="w-full max-w-md rounded-xl bg-neutral-900 border border-neutral-800 shadow-2xl p-5">
            <h3 class="text-lg font-bold text-neutral-100">Сменить номер профиля</h3>
            <p class="mt-1 text-sm text-neutral-400">
                Вы можете сменить номер профиля за 25 <img src="/img/misc/emerald.png" class="inline-block w-4 h-4 align-text-bottom object-contain" alt="изумруды">.
                Введите новый 4-значный номер и нажмите подтвердить!
            </p>
            <input type="text" inputmode="numeric" maxlength="4" x-model="numberDraft" placeholder="0000"
                @input="numberDraft = numberDraft.replace(/\D/g, '').slice(0, 4)"
                class="mt-4 w-full px-3 py-2 rounded-lg bg-neutral-950 border border-neutral-800 text-neutral-100 font-mono tracking-[0.3em] focus:border-neutral-600 focus:outline-none appearance-none">
            <div class="mt-5 flex items-center justify-end gap-2">
                <button type="button" @click="numberOpen = false"
                    class="px-4 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-sm font-semibold text-neutral-200">Отмена</button>
                <button type="button" @click="changeNumber()" :disabled="busy"
                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold disabled:opacity-50">
                    Сменить за 25 <img src="/img/misc/emerald.png" class="w-4 h-4 object-contain" alt="изумруды">
                </button>
            </div>
        </div>
    </div>

    <!-- Модалка: смена фона/аватара профиля (каталог косметики) -->
    <div x-show="cosmeticOpen" x-cloak x-transition.opacity.duration.150ms
        class="fixed inset-0 z-[120] flex items-center justify-center px-4 py-6 bg-black/70" @click.self="cosmeticOpen = false">
        <div class="w-full max-w-2xl max-h-[85vh] flex flex-col rounded-xl bg-[#141414] border border-neutral-800 shadow-2xl overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-neutral-800">
                <h3 class="text-lg font-bold text-neutral-100" x-text="cosmeticType === 'avatar' ? 'Сменить аватар' : 'Сменить фон'"></h3>
                <button type="button" @click="cosmeticOpen = false" class="w-8 h-8 rounded-lg bg-neutral-900 hover:bg-neutral-800 border border-neutral-800 text-neutral-300" aria-label="Закрыть">×</button>
            </div>
            <div class="no-scrollbar overflow-y-auto px-5 py-4">
                <p class="text-xs text-neutral-500 mb-3">Доступно из вашей коллекции. Скоро — открытие новых фонов и аватаров в сундуках.</p>
                <div class="grid gap-3" :class="cosmeticType === 'avatar' ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-1 sm:grid-cols-2'">
                    <template x-for="opt in cosmeticOptions" :key="opt.code">
                        <button type="button" @click="applyCosmetic(opt)"
                            :disabled="cosmeticBusy"
                            class="group relative text-left rounded-xl overflow-hidden border transition-colors"
                            :class="opt.active ? 'border-[#f8b896] ring-1 ring-[#f8b896]' : (opt.locked ? 'border-neutral-800 opacity-60' : 'border-neutral-800 hover:border-neutral-600')"
                            :style="cosmeticType === 'bg'
                                ? 'background-image: linear-gradient(to top, rgba(0,0,0,0.75), rgba(0,0,0,0.15)), url(' + cosmeticThumb(opt) + '); background-size: cover; background-position: center; min-height: 6.5rem;'
                                : 'background: #171717;'">
                            <template x-if="cosmeticType === 'avatar'">
                                <div class="flex flex-col items-center justify-center gap-1.5 py-4">
                                    <img :src="cosmeticThumb(opt)" class="w-16 h-16 object-contain" style="image-rendering: pixelated;" alt="">
                                    <span class="text-xs font-semibold text-neutral-200" x-text="opt.name"></span>
                                    <span class="text-[10px] uppercase tracking-wider text-neutral-500" x-text="opt.rarity"></span>
                                </div>
                            </template>
                            <template x-if="cosmeticType === 'bg'">
                                <div class="flex flex-col justify-end h-full p-3" style="min-height: 6.5rem;">
                                    <span class="text-sm font-semibold text-white drop-shadow" x-text="opt.name"></span>
                                    <span class="text-[10px] uppercase tracking-wider text-neutral-300" x-text="opt.rarity"></span>
                                </div>
                            </template>
                            <span x-show="opt.active" class="absolute top-2 right-2 text-[10px] font-bold px-2 py-0.5 rounded-full bg-[#f8b896] text-neutral-900">Выбрано</span>
                            <span x-show="opt.locked" class="absolute top-2 left-2 inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-neutral-900/90 border border-neutral-700 text-neutral-300">
                                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                                Открывается в Коллекциях
                            </span>
                        </button>
                    </template>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2 px-5 py-3 border-t border-neutral-800">
                <button type="button" @click="cosmeticOpen = false"
                    class="px-4 py-2 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-sm font-semibold text-neutral-200">Закрыть</button>
            </div>
        </div>
    </div>

    <!-- Модалка: подтверждение распределения -->
    <div x-show="doneOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center px-4 bg-black/70" @click.self="doneOpen = false">
        <div class="w-full max-w-sm rounded-xl bg-neutral-900 border border-neutral-800 shadow-2xl p-5 text-center">
            <h3 class="text-lg font-bold text-emerald-400">Готово!</h3>
            <p class="mt-2 text-sm text-neutral-300">Ваши характеристики обновлены!</p>
            <button type="button" @click="doneOpen = false"
                class="mt-5 w-full px-4 py-2 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 text-sm font-semibold">ОК</button>
        </div>
    </div>

