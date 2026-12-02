<script>
function marketMyListings(opts = {}) {
    return {
        listings: [], page: 1, totalPages: 1, totalItems: 0,
        activeCount: 0, maxListings: opts.maxListings || 50,
        busy: false, multiMode: false, selected: [],

        fmt(n) { return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0)); },

        /** Сколько продавец получит с лота: кошелёк без комиссии, банк — с удержанием 2.5%. */
        sellerNet(it) {
            const base = (Number(it.price) || 0) * (Number(it.quantity) || 0);
            return Number(it.payout_to_bank) === 1 ? Math.max(0, base - Math.ceil(base * 0.025)) : base;
        },

        async load() {
            this.busy = true;
            try {
                const params = new URLSearchParams(window.location.search);
                params.set('page', String(this.page));
                const data = await Game.get('/market/myListingsData?' + params.toString());
                if (data && data.success) {
                    this.listings = data.listings || [];
                    this.page = data.page || 1;
                    this.totalPages = data.total_pages || 1;
                    this.totalItems = data.total_items || 0;
                    this.activeCount = data.active_count || 0;
                    this.selected = this.selected.filter(id => this.listings.some(it => it.id === id));
                }
            } finally { this.busy = false; }
        },

        async goPage(p) {
            const target = Math.max(1, Math.min(this.totalPages, p));
            if (this.busy || target === this.page) return;
            this.page = target;
            const url = new URL(window.location.href);
            url.searchParams.set('page', String(this.page));
            window.history.replaceState({}, '', url.toString());
            await this.load();
        },

        toggleMulti() {
            this.multiMode = !this.multiMode;
            if (!this.multiMode) this.selected = [];
        },
        selectAll() { this.selected = this.listings.map(it => it.id); },
        toggle(id) {
            const i = this.selected.indexOf(id);
            if (i >= 0) this.selected.splice(i, 1); else this.selected.push(id);
        },

        async cancelOne(id) {
            const c = await Swal.fire({ title: 'Снять лот?', text: 'Предмет вернётся в инвентарь.', icon: 'question', showCancelButton: true, confirmButtonText: 'Снять', cancelButtonText: 'Отмена' });
            if (!c.isConfirmed) return;
            const data = await Game.post('/market/cancel', { listing_id: id });
            if (data._blocked) return;
            Game.toast(data.message, data.success ? 'success' : 'error');
            if (data.success) await this.load();
        },

        async cancelSelected() {
            if (!this.selected.length) return;
            const c = await Swal.fire({ title: 'Снять выбранные?', text: 'Лотов: ' + this.selected.length, icon: 'question', showCancelButton: true, confirmButtonText: 'Снять', cancelButtonText: 'Отмена' });
            if (!c.isConfirmed) return;
            const data = await Game.post('/market/cancel-bulk', { ids: this.selected.join(',') });
            if (data._blocked) return;
            Game.toast(data.message, data.success ? 'success' : 'error');
            if (data.success) { this.selected = []; await this.load(); }
        },
    };
}
</script>
