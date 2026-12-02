<div class="market-scroll overflow-x-auto lg:overflow-x-visible rounded-xl border border-slate-800">
    <table class="w-full min-w-[680px] lg:min-w-0 table-fixed text-sm">
        <colgroup>
            <col>
            <col style="width:6.5rem">
            <col style="width:10.5rem">
            <col style="width:9rem">
            <col style="width:6rem">
        </colgroup>
        <thead>
            <tr class="border-b border-slate-700 text-slate-300">
                <th x-show="multiMode" class="py-2.5 pl-3 w-8"></th>
                <th class="py-2.5 pr-2 text-left font-semibold" :class="multiMode ? 'pl-1' : 'pl-3'">Предмет</th>
                <th class="py-2.5 px-2 text-center font-semibold">Ур.</th>
                <th class="py-2.5 px-2 text-center font-semibold">Статы</th>
                <th class="py-2.5 px-2 text-right font-semibold">Цена</th>
                <th class="py-2.5 pr-3 text-right font-semibold"></th>
            </tr>
        </thead>
        <tbody>
            <template x-for="it in listings" :key="it.id">
                <tr class="border-b border-slate-800 hover:bg-slate-800/40">
                    <td x-show="multiMode" class="py-2.5 pl-3">
                        <input type="checkbox" class="accent-red-500 cursor-pointer" :checked="selected.includes(it.id)" @change="toggle(it.id)">
                    </td>
                    <td class="py-2.5 pr-2" :class="multiMode ? 'pl-1' : 'pl-3'">
                        <div class="flex items-center gap-2">
                            <template x-if="it.icon"><img :src="it.icon" class="w-7 h-7 shrink-0 object-contain" alt=""></template>
                            <template x-if="!it.icon"><span class="text-xl" x-text="it.emoji"></span></template>
                            <div class="min-w-0">
                                <a :href="'/item/inspect/' + it.item_id" :class="it.rarity_class" class="font-semibold hover:underline" x-text="it.name + (it.quantity > 1 ? (' ×' + it.quantity) : '')"></a>
                                <div class="text-[11px] text-slate-500" x-text="'Выставлен ' + it.created_ago"></div>
                            </div>
                        </div>
                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px]">
                            <span class="rounded bg-neutral-800 px-1.5 py-0.5 text-slate-400" x-text="it.payout_to_bank === 1 ? 'В банк +2.5%' : 'В кошелёк'"></span>
                            <span class="inline-flex items-center gap-1 text-slate-500">
                                Вам: <img src="/img/misc/coin.png" class="h-3 w-3 shrink-0 object-contain" alt="">
                                <span class="text-slate-300" x-text="fmt(sellerNet(it))"></span>
                            </span>
                        </div>
                    </td>
                    <td class="py-2.5 px-2 text-center text-slate-300" x-text="it.item_level > 0 ? ('Ур. ' + it.item_level) : '—'"></td>
                    <td class="py-2.5 px-2 text-center text-slate-300">
                        <template x-if="it.stat_label">
                            <span class="inline-flex items-center gap-1"><span class="text-emerald-300" x-text="'+' + it.stat_value"></span> <span class="text-slate-400" x-text="it.stat_label"></span></span>
                        </template>
                        <template x-if="!it.stat_label"><span class="text-slate-500">—</span></template>
                    </td>
                    <td class="py-2.5 px-2 text-right whitespace-nowrap text-amber-300 font-semibold">
                        <img src="/img/misc/coin.png" class="inline w-4 h-4 align-middle object-contain" alt=""> <span x-text="fmt(it.price)"></span>
                    </td>
                    <td class="py-2.5 pr-3 text-right">
                        <button type="button" @click="cancelOne(it.id)" class="shrink-0 whitespace-nowrap rounded-lg bg-red-600 hover:bg-red-500 px-3 py-1.5 text-xs font-semibold text-white">Снять</button>
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
    <p x-show="!listings.length" x-cloak class="py-10 text-center text-slate-500">У вас пока нет активных лотов.</p>
</div>

<div x-show="totalPages > 1" x-cloak class="flex flex-wrap items-center justify-center gap-2">
    <button type="button" @click="goPage(page - 1)" :disabled="page <= 1 || busy" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">← Назад</button>
    <span class="text-sm text-slate-400"><span x-text="page"></span> / <span x-text="totalPages"></span></span>
    <button type="button" @click="goPage(page + 1)" :disabled="page >= totalPages || busy" class="rounded-md bg-slate-600 px-3 py-1 text-xs hover:bg-slate-500 disabled:opacity-40 disabled:cursor-not-allowed">Вперёд →</button>
</div>
