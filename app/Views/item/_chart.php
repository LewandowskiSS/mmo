<div class="rounded-xl border border-neutral-800 bg-[#141414] p-5" x-data="marketPriceChart(<?= htmlspecialchars(json_encode($chart, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)" x-init="init()">
    <h2 class="font-semibold text-slate-200 mb-3 flex items-center gap-2"><img src="/img/misc/coin.png" class="h-5 w-5 object-contain" alt=""> Динамика средней цены</h2>
    <div class="relative h-64 w-full">
        <canvas x-ref="canvas"></canvas>
        <p x-show="!points.length" class="absolute inset-0 flex items-center justify-center text-center text-slate-500">Сделок ещё не было — график появится после первых продаж.</p>
    </div>
</div>

<script>
function marketPriceChart(points) {
    return {
        points: points || [],
        chart: null,
        init() {
            if (!this.points.length || typeof Chart === 'undefined') return;
            const labels = this.points.map(p => {
                const d = new Date(p.date + 'T00:00:00');
                return d.toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' });
            });
            const data = this.points.map(p => p.avg);

            this.chart = new Chart(this.$refs.canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'Средняя цена',
                        data,
                        borderColor: '#fbbf24',
                        backgroundColor: 'rgba(251,191,36,0.22)',
                        fill: true,
                        tension: 0.3,
                        pointRadius: 2,
                        pointBackgroundColor: '#fbbf24',
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#141414',
                            borderColor: 'rgba(255,255,255,0.08)',
                            borderWidth: 1,
                            callbacks: { label: (ctx) => ' ' + ctx.parsed.y.toLocaleString('ru-RU') + ' золота' },
                        },
                    },
                    scales: {
                        x: { grid: { color: 'rgba(255,255,255,0.05)' }, ticks: { color: '#a1a1aa' } },
                        y: { grid: { color: 'rgba(255,255,255,0.06)' }, ticks: { color: '#a1a1aa', callback: (v) => Number(v).toLocaleString('ru-RU') }, beginAtZero: true },
                    },
                },
            });
        },
    };
}
</script>
