<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div x-data="usernameColourPage()" x-init="init()" class="space-y-5">
    <!-- Карточка «Текущий цвет» -->
    <div class="rounded-2xl border border-neutral-800 bg-neutral-900/80 p-5">
        <div class="flex items-center justify-between gap-3 mb-3">
            <h1 class="text-lg font-bold text-white">Цвет никнейма</h1>
            <span class="inline-flex items-center gap-1.5 text-sm text-emerald-300 font-semibold">
                <img src="<?= base_url('img/misc/emerald.png') ?>" class="w-4 h-4 object-contain" style="image-rendering: pixelated;" alt="">
                <span x-text="fmt(diamonds)" title="<?= (int) $diamonds ?>"><?= (int) $diamonds ?></span>
            </span>
        </div>
        <div class="rounded-xl bg-neutral-950/60 border border-neutral-800 py-8 flex items-center justify-center">
            <span class="text-3xl font-bold" :class="activeClass" :style="activeStyle" x-text="nameLabel"></span>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" @click="openCreate()" class="px-4 py-2.5 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] text-neutral-900 font-semibold transition-colors">Создать новый цвет</button>
            <button type="button" @click="reset()" :disabled="busy || !activeId" class="px-4 py-2.5 rounded-lg border border-neutral-700 text-neutral-200 hover:bg-neutral-800 transition-colors disabled:opacity-50">Сбросить по умолчанию</button>
        </div>
    </div>

    <!-- Список сохранённых стилей -->
    <div>
        <h2 class="text-sm uppercase tracking-wider text-neutral-400 mb-3">Сохранённые стили</h2>
        <template x-if="colours.length === 0">
            <p class="text-sm text-neutral-500 rounded-xl border border-dashed border-neutral-800 px-4 py-8 text-center">Пока нет сохранённых стилей. Создайте первый!</p>
        </template>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <template x-for="c in colours" :key="c.id">
                <div class="rounded-xl border border-neutral-800 bg-neutral-900/70 p-4 flex flex-col gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs uppercase tracking-wide text-neutral-400" x-text="typeLabel(c)"></span>
                        <span x-show="c.id === activeId" class="text-[11px] font-semibold text-emerald-300 border border-emerald-700/50 rounded-full px-2 py-0.5">Надето</span>
                    </div>
                    <div class="rounded-lg bg-neutral-950/60 py-4 flex items-center justify-center">
                        <span class="text-xl font-bold" :class="c.class" :style="c.style" x-text="nameLabel"></span>
                    </div>
                    <div class="flex gap-2 pt-1">
                        <button type="button" @click="equip(c)" :disabled="busy || c.id === activeId" class="flex-1 px-3 py-1.5 rounded-lg bg-neutral-800 hover:bg-neutral-700 text-neutral-100 text-sm transition-colors disabled:opacity-40">Надеть</button>
                        <button type="button" @click="remove(c)" :disabled="busy" class="px-3 py-1.5 rounded-lg border border-red-900/60 text-red-300 hover:bg-red-950/30 text-sm transition-colors disabled:opacity-40">Удалить</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

<?= $this->include('user/username_colour_modal') ?>
</div>

<?= $this->include('user/username_colour_scripts') ?>

<?= $this->endSection() ?>