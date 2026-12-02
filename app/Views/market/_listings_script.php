<script>
function marketListings(initial = {}) {
    return {
        listings: initial.listings || [],
        page: initial.page || 1,
        totalPages: initial.total_pages || 1,
        totalItems: initial.total_items || 0,
        feeRate: initial.fee_rate || 0.025,
        busy: false,

        buyOpen: false,
        buyItem: null,
        payFromBank: false,
        buying: false,
        wallet: (initial.wallet ?? 0),
        bank: (initial.bank ?? 0),

        get buyTotal() {
            if (!this.buyItem) return 0;
            const base = this.buyItem.price * this.buyItem.quantity;
            return this.payFromBank ? Math.ceil(base * (1 + this.feeRate)) : base;
        },

        fmt(n) { return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0)); },

        async reload() {
            this.busy = true;
            try {
                const params = new URLSearchParams(window.location.search);
                params.set('page', String(this.page));
                const data = await Game.get('/market/listingsData?' + params.toString());
                if (data && data.success) {
                    this.listings = data.listings || [];
                    this.page = data.page || 1;
                    this.totalPages = data.total_pages || 1;
                    this.totalItems = data.total_items || 0;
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
            await this.reload();
        },

        filterSeller(id) {
            const url = new URL(window.location.href);
            url.searchParams.set('seller_id', String(id));
            url.searchParams.delete('page');
            window.location.href = url.toString();
        },

        openBuy(it) {
            this.buyItem = it;
            this.payFromBank = false;
            this.buyOpen = true;
        },

        async confirmBuy() {
            if (!this.buyItem || this.buying) return;
            this.buying = true;
            try {
                const data = await Game.post('/market/buy', {
                    listing_id: this.buyItem.id,
                    pay_from: this.payFromBank ? 'bank' : 'wallet',
                    quantity: this.buyItem.quantity,
                });
                if (data._blocked) return;
                if (data.success) {
                    Game.toast(data.message, 'success');
                    if (data.state) Game.updateState(data.state);
                    this.buyOpen = false;
                    await this.reload();
                } else {
                    Game.toast(data.message || 'Не удалось купить', 'error');
                    if (data.sold) { this.buyOpen = false; await this.reload(); }
                }
            } catch (e) {
                Game.toast('Ошибка соединения', 'error');
            } finally { this.buying = false; }
        },
    };
}
</script>
