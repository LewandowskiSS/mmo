/**
 * Страница «Коллекции» (/collections): Alpine-компонент collectionsPage.
 * Вкладки, поиск/фильтры через GET /collections/data, меню карточек, модалки.
 */
(function () {
    document.addEventListener('alpine:init', () => {
        Alpine.data('collectionsPage', (seed = {}) => ({
            data: seed || {},
            tab: (seed && seed.tab) || 'items',
            query: (seed && seed.q) || '',
            filter: (seed && seed.filter) || 'all',
            isOwn: false,
            loading: false,
            menuOpen: null,
            openMenuId: null,
            detailOpen: false,
            detail: null,
            previewOpen: false,
            chestBusy: false,
            chestModalOpen: false,
            avatarPreview: '',

            init() {
                this.isOwn = !!(this.data && this.data.is_own);
                this.avatarPreview = this.data.avatar_url || '';
            },

            /** Порядок вкладок: Аватары → Предметы → Фоны. */
            get tabKeys() {
                return (this.data && Array.isArray(this.data.tabs_order) && this.data.tabs_order.length)
                    ? this.data.tabs_order
                    : ['avatars', 'items', 'backgrounds'];
            },

            /** Подпись вкладки по ключу (нужна геттером: внутри x-for `data` — это итерация). */
            tabLabel(key) {
                return (this.data && this.data.tabs && this.data.tabs[key]) ? this.data.tabs[key].label : '';
            },

            /** Счётчик `собрано / всего` вкладки. */
            tabCounter(key) {
                const t = this.data && this.data.tabs ? this.data.tabs[key] : null;
                return t ? (t.owned + ' / ' + t.total) : '0 / 0';
            },

            /** Текущая вкладка — предметы (у них есть поиск/фильтры/редкости). */
            get isItemsTab() {
                return this.tab === 'items';
            },

            get cards() {
                return (this.data && this.data.cards) || [];
            },

            get totalOwned() {
                return this.data && this.data.total ? this.data.total.owned : 0;
            },

            get totalAll() {
                return this.data && this.data.total ? this.data.total.total : 0;
            },

            get totalPercent() {
                return this.data && this.data.total ? this.data.total.percent : 0;
            },

            get chest() {
                return (this.data && this.data.chest) || {};
            },

            get chestInStep() {
                return Number(this.chest.in_step) || 0;
            },

            get chestStep() {
                return Number(this.chest.step) || 30;
            },

            get chestPercent() {
                const pct = Number(this.chest.percent);
                return Number.isFinite(pct) ? pct : 0;
            },

            get chestClaimable() {
                return !!this.chest.claimable;
            },

            get chestToNext() {
                return Number(this.chest.to_next) || 0;
            },

            /** Возможные награды следующего сундука (для модалки). */
            get chestReward() {
                const milestone = Number(this.chest.next_milestone) || this.chestStep;
                return {
                    gold: 250 + milestone * 10,
                    diamonds: Math.max(1, Math.floor(milestone / 10)),
                };
            },

            get chestCount() {
                const claimed = this.data && this.data.chest ? this.data.chest.claimed : null;
                return claimed && typeof claimed === 'object' ? Object.keys(claimed).length : 0;
            },

            /** Открыть модалку сундука. */
            openChest() {
                this.chestModalOpen = true;
            },

            /** Сброс фильтров и поиска (пустой результат сетки). */
            resetFilters() {
                this.query = '';
                this.filter = 'all';
                this.reload(1);
            },

            syncUrl() {
                const params = new URLSearchParams();
                params.set('tab', this.tab);
                if (this.filter !== 'all') params.set('filter', this.filter);
                if (this.query) params.set('q', this.query);
                if (this.data && this.data.page > 1) params.set('page', String(this.data.page));
                const path = (this.data && this.data.back_url) || '/collections';
                try {
                    history.replaceState(null, '', path + '?' + params.toString());
                } catch (e) {
                    // старые браузеры: просто не меняем адресную строку
                }
            },

            async reload(page = 1) {
                if (this.loading) return;
                this.loading = true;
                this.menuOpen = null;
                try {
                    const params = new URLSearchParams({
                        tab: this.tab,
                        page: String(Math.max(1, Number(page) || 1)),
                        q: this.query || '',
                        filter: this.filter,
                        character_id: String((this.data && this.data.character_id) || 0),
                    });
                    const res = await Game.get('/collections/data?' + params.toString());
                    if (res && res.success && res.data) {
                        this.data = res.data;
                        this.isOwn = !!res.is_own;
                        this.syncUrl();
                    }
                } catch (e) {
                    Game.toast('Не удалось загрузить коллекцию', 'error');
                } finally {
                    this.loading = false;
                }
            },

            switchTab(key) {
                if (this.tab === key) return;
                this.tab = key;
                this.reload(1);
            },

            setFilter(value) {
                if (this.filter === value) return;
                this.filter = value;
                this.reload(1);
            },

            /** Уникальный ключ карточки для открытого меню `•••`. */
            menuKey(card) {
                return card ? card.entity_type + ':' + card.entity_id : '';
            },

            /** Клик вне карточки/меню: закрыть дропдаун. */
            closeMenu() {
                this.openMenuId = null;
                this.menuOpen = null;
            },

            toggleMenu(card) {
                const key = this.menuKey(card);
                this.openMenuId = this.openMenuId === key ? null : key;
                this.menuOpen = this.openMenuId;
            },

            openDetails(card) {
                this.detail = card;
                this.previewOpen = false;
                this.openMenuId = null;
                this.menuOpen = null;
                this.detailOpen = true;
            },

            async applyCosmetic(card) {
                if (!card || !card.code) return;
                try {
                    const data = await Game.post('/character/set-cosmetic', { type: card.set_type, code: card.code }, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) {
                        this.detailOpen = false;
                        Game.applyCosmetics({
                            type: data.type,
                            code: data.code,
                            path: data.path,
                            profile_bg: data.character && data.character.cosmetics ? data.character.cosmetics.bg : undefined,
                            profile_avatar: data.character && data.character.cosmetics ? data.character.cosmetics.avatar : undefined,
                        });
                        this.cards.forEach((c) => {
                            c.active = c.code === card.code;
                        });
                    }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                }
            },

            chestAction() {
                if (!this.data || !this.data.chest) return;
                if (this.data.chest.claimable) {
                    this.claimChest();
                    return;
                }
                this.chestModalOpen = true;
            },

            /** Открыть сундук из модалки (только когда порог набран). */
            claimFromModal() {
                this.chestModalOpen = false;
                this.claimChest();
            },

            async claimChest() {
                if (this.chestBusy || !this.data || !this.data.chest || !this.data.chest.claimable) return;
                this.chestBusy = true;
                try {
                    const data = await Game.post('/collections/claim-chest', { tab: this.tab }, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.state) Game.updateState(data.state);
                    await this.reload((this.data && this.data.page) || 1);
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.chestBusy = false;
                }
            },
        }));
    });
})();
