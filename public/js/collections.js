<?php

/**
 * Страница «Коллекции» (/collections): Alpine-компонент collectionsPage.
 *
 * Вкладки предметов/фонов/аватаров, поиск и фильтры через GET /collections/data,
 * меню карточек, модалка осмотра, предпросмотр косметики и наградной сундук.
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

            get cards() {
                return (this.data && this.data.cards) || [];
            },

            get chestCount() {
                const claimed = this.data && this.data.chest ? this.data.chest.claimed : null;
                return claimed ? Object.keys(claimed).length : 0;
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

            toggleMenu(card) {
                const key = card.entity_type + ':' + card.entity_id;
                this.menuOpen = this.menuOpen === key ? null : key;
            },

            openDetails(card) {
                this.detail = card;
                this.previewOpen = false;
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

            async claimChest() {
                if (this.chestBusy) return;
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
