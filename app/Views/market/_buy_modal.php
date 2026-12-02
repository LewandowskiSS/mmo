<div x-show="buyOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="buyOpen = false">
    <div x-show="buyOpen" x-transition class="w-full max-w-md rounded-2xl border border-neutral-700 bg-[#171717] p-6 text-slate-200">
        <template x-if="buyItem">
            <div class="space-y-4">
                <div class="flex items-center gap-3">
                    <template x-if="buyItem.icon"><img :src="buyItem.icon" class="h-12 w-12 object-contain" alt=""></template>
                    <div>
                        <p class="font-bold text-lg" :class="buyItem.rarity_class" x-text="buyItem.name"></p>
                        <p class="text-xs text-slate-500" x-text="buyItem.rarity_name + ' · ' + buyItem.type_name + ' · Выставлен ' + buyItem.created_ago"></p>
                    </div>
                </div>

                <div class="rounded-lg bg-neutral-800/70 p-3 text-sm space-y-1.5">
                    <div class="flex justify-between"><span class="text-slate-400">Цена за 1 шт.</span>
                        <span class="text-amber-300"><img src="/img/misc/coin.png" class="inline w-4 h-4 align-middle object-contain" alt=""> <span x-text="fmt(buyItem.price)"></span></span></div>
                    <div class="flex justify-between"><span class="text-slate-400">Количество</span><span x-text="'×' + buyItem.quantity"></span></div>
                    <div class="flex justify-between border-t border-neutral-700 pt-1.5"><span class="text-slate-400">Итого</span>
                        <span class="font-bold text-amber-300"><img src="/img/misc/coin.png" class="inline w-4 h-4 align-middle object-contain" alt=""> <span x-text="fmt(buyTotal)"></span></span></div>
                </div>

                <label class="flex items-center justify-between rounded-lg border border-slate-700 bg-neutral-800/40 px-3 py-2 text-sm cursor-pointer">
                    <span>Оплатить с банка <span class="text-amber-400">(+2.5% комиссия)</span></span>
                    <input type="checkbox" x-model="payFromBank" class="w-4 h-4 accent-emerald-500">
                </label>
                <p x-show="payFromBank" x-cloak class="text-xs text-slate-400">Списание с банковского счёта: <span class="text-slate-200" x-text="fmt(bank)"></span> золота доступно.</p>
                <p x-show="!payFromBank" x-cloak class="text-xs text-slate-400">Списание из кошелька: <span class="text-slate-200" x-text="fmt(wallet)"></span> золота доступно.</p>

                <div class="flex gap-2 pt-1">
                    <button type="button" @click="confirmBuy()" :disabled="buying" class="flex-1 rounded-lg bg-[#f8b896] hover:bg-[#f5a67c] px-4 py-2.5 text-sm font-bold text-neutral-900 disabled:opacity-60">
                        <span x-show="!buying">Купить предмет</span><span x-show="buying" x-cloak>Покупаем...</span>
                    </button>
                    <button type="button" @click="buyOpen = false" class="rounded-lg bg-slate-700 hover:bg-slate-600 px-4 py-2.5 text-sm font-semibold text-white">Закрыть</button>
                </div>
            </div>
        </template>
    </div>
</div>
