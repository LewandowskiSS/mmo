    <!-- Модалка «Создать новый цвет» -->
    <div x-show="createOpen" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/70 overflow-y-auto" @click.self="createOpen = false">
        <div class="w-full max-w-lg rounded-2xl bg-[#141414] border border-neutral-800 shadow-2xl overflow-hidden my-auto" x-show="createOpen" x-transition>
            <div class="flex items-center justify-between gap-3 p-5 border-b border-neutral-800">
                <h2 class="font-semibold text-neutral-100">Создать новый цвет</h2>
                <button type="button" @click="createOpen = false" class="text-neutral-400 hover:text-white text-xl leading-none">×</button>
            </div>

            <div class="p-5 space-y-4 max-h-[70vh] overflow-y-auto no-scrollbar">
                <!-- Живое превью -->
                <div class="rounded-xl bg-neutral-950/70 border border-neutral-800 py-7 flex items-center justify-center">
                    <span class="text-3xl font-bold" :class="previewClass" :style="previewStyle" x-text="nameLabel"></span>
                </div>

                <!-- Тип стиля -->
                <div class="grid grid-cols-2 gap-2">
                    <template x-for="t in types" :key="t.key">
                        <button type="button" @click="setType(t.key)"
                            class="rounded-lg border px-3 py-2 text-left text-sm transition-colors"
                            :class="form.styleType === t.key ? 'border-[#f8b896] bg-[#f8b896]/10 text-white' : 'border-neutral-800 bg-neutral-900 text-neutral-300 hover:border-neutral-700'">
                            <span class="block font-semibold" x-text="t.label"></span>
                            <span class="inline-flex items-center gap-1 text-xs text-emerald-300 mt-0.5">
                                <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-3.5 h-3.5 object-contain" style="image-rendering: pixelated;" alt="">
                                <span x-text="t.price"></span>
                            </span>
                        </button>
                    </template>
                </div>

                <!-- Пресеты редкостей -->
                <div x-show="form.styleType === 'preset'" x-cloak class="space-y-2">
                    <p class="text-xs text-neutral-400">Выберите анимацию редкости:</p>
                    <div class="grid grid-cols-2 gap-2">
                        <template x-for="p in presets" :key="p.code">
                            <button type="button" @click="form.presetCode = p.code"
                                class="rounded-lg border px-3 py-2 text-sm transition-colors"
                                :class="form.presetCode === p.code ? 'border-[#f8b896] bg-[#f8b896]/10' : 'border-neutral-800 bg-neutral-900 hover:border-neutral-700'">
                                <span class="font-bold" :class="p.class" x-text="p.label"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Цвета (solid/gradient/animated) -->
                <div x-show="form.styleType !== 'preset'" x-cloak class="space-y-3">
                    <template x-for="(color, idx) in form.colors" :key="idx">
                        <div class="flex items-center gap-3">
                            <input type="color" :value="color" @input="form.colors[idx] = $event.target.value"
                                class="w-10 h-10 rounded-lg bg-transparent border border-neutral-700 cursor-pointer">
                            <input type="text" :value="color" @input="form.colors[idx] = $event.target.value" maxlength="7"
                                class="flex-1 px-3 py-2 rounded-lg bg-neutral-900 border border-neutral-800 text-sm font-mono text-neutral-200 focus:border-[#f8b896] focus:outline-none">
                            <button type="button" x-show="form.colors.length > minColors && form.styleType !== 'solid'" @click="removeColor(idx)"
                                class="text-red-400 hover:text-red-300 px-2" title="Удалить цвет">×</button>
                        </div>
                    </template>
                    <div class="flex items-center gap-2">
                        <button type="button" x-show="form.styleType !== 'solid' && form.colors.length < maxColors" @click="addColor()"
                            class="px-3 py-1.5 rounded-lg border border-neutral-700 text-neutral-200 text-sm hover:bg-neutral-800 transition-colors">Добавить цвет</button>
                    </div>

                    <!-- Угол (gradient/animated) -->
                    <div x-show="form.styleType !== 'solid'" x-cloak class="space-y-1">
                        <label class="text-xs text-neutral-400">Угол: <span x-text="form.angle + '°'"></span></label>
                        <input type="range" min="0" max="360" x-model.number="form.angle" class="w-full accent-[#f8b896]">
                    </div>
                </div>

                <!-- Предупреждение -->
                <div class="rounded-lg border border-amber-700/40 bg-amber-950/20 px-3 py-2.5 text-xs text-amber-200 leading-snug">
                    Запрещены невидимые и слишком тёмные цвета — они нечитаемы на тёмном фоне. Сервер отклонит такие цвета.
                </div>
            </div>

            <div class="p-5 border-t border-neutral-800">
                <button type="button" @click="create()" :disabled="busy || diamonds < currentPrice"
                    class="w-full inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold transition-colors disabled:opacity-50">
                    Создать цвет за <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-4 h-4 object-contain inline-block" style="image-rendering: pixelated;" alt=""><span x-text="currentPrice"></span>
                </button>
            </div>
        </div>
    </div>
