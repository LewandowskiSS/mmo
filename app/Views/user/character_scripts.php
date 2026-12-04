<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('characterPage', () => {
        const seed = window.__CHAR_SEED__ || {};
        return {
            characterId: seed.id || 0,
            name: seed.name || '',
            tag: seed.tag || '0000',
            level: seed.level || 1,
            motto: seed.motto || '',
            diamonds: seed.diamonds || 0,
            statPoints: seed.stat_points || 0,
            stats: seed.stats || { attack: {}, defense: {} },
            skills: seed.skills || { mining_level: 1, crafting_level: 1 },
            progress: seed.progress || { hp: 0, max_hp: 1, hp_percent: 0, energy: 0, max_energy: 1, energy_percent: 0 },
            slots: seed.slots || [],
            nameStyle: seed.nameStyle || '',
            nameClass: seed.nameClass || '',
            cosmetics: seed.cosmetics || { bg: 'img/bg/default.png', avatar: 'img/avatars/default.png', options: { background: [], avatar: [] } },

            cosmeticOpen: false,
            cosmeticType: 'bg',
            cosmeticBusy: false,

            tabs: [
                { key: 'person', label: 'Персонаж' },
                { key: 'equipment', label: 'Снаряжение' },
                { key: 'bonus', label: 'Бонус' },
                { key: 'total', label: 'Итого' },
            ],
            tab: 'person',

            customizeOpen: false,
            allocateOpen: false,
            allocateStat: 'attack',
            allocateAmount: 1,
            mottoOpen: false,
            mottoDraft: seed.motto || '',
            renameOpen: false,
            renameDraft: '',
            numberOpen: false,
            numberDraft: '',
            doneOpen: false,
            busy: false,

            sliceValue(key) {
                const s = this.stats[key] || {};
                switch (this.tab) {
                    case 'person': return s.person || 0;
                    case 'equipment': return s.equipped || 0;
                    case 'bonus': return s.bonus || 0;
                    default: return s.total || 0;
                }
            },

            rarityClass(r) {
                const map = {
                    common: 'rarity-common', uncommon: 'rarity-uncommon', rare: 'rarity-rare',
                    elite: 'rarity-elite', epic: 'rarity-epic', legendary: 'rarity-legendary',
                    celestial: 'rarity-celestial', exotic: 'rarity-exotic', mythic: 'rarity-mythic',
                    ancient: 'rarity-ancient-textured',
                };
                return map[r] || 'text-neutral-200';
            },

            applyCharacter(c) {
                if (!c) return;
                this.name = c.name;
                this.tag = c.tag;
                this.level = c.level;
                this.motto = c.motto;
                this.diamonds = c.diamonds;
                this.statPoints = c.stat_points;
                this.stats = c.stats;
                this.skills = c.skills;
                this.progress = c.progress;
                if (c.slots) this.slots = c.slots;
                if (c.cosmetics) this.cosmetics = c.cosmetics;
                if (c.nameStyle !== undefined) this.nameStyle = c.nameStyle || '';
                if (c.nameClass !== undefined) this.nameClass = c.nameClass || '';
                // Синхронизируем шапку/сайдбар с новым именем и номером.
                const root = document.querySelector('[x-data^="layout("]');
                const layout = root && window.Alpine ? Alpine.$data(root) : null;
                if (layout && layout.st) {
                    layout.st.name = c.name;
                    layout.st.tag = c.tag;
                    layout.st.diamonds = c.diamonds;
                    layout.st.freeStatPoints = c.stat_points;
                }
            },

            closeModals() {
                this.allocateOpen = false;
                this.mottoOpen = false;
                this.renameOpen = false;
                this.numberOpen = false;
                this.doneOpen = false;
                this.cosmeticOpen = false;
                this.customizeOpen = false;
            },

            /* --- Косметика профиля: фон и пиксельный аватар --- */

            assetUrl(path) {
                return '/' + String(path || '').replace(/^\/+/, '');
            },

            heroBgStyle() {
                const url = this.assetUrl(this.cosmetics.bg);
                return 'background-image: linear-gradient(to left, rgba(0,0,0,0.1), rgba(0,0,0,0.6)), url(' +
                    JSON.stringify(url) + '); background-size: cover; background-position: center;';
            },

            avatarUrl() {
                return this.assetUrl(this.cosmetics.avatar);
            },

            cosmeticThumb(opt) {
                return opt && opt.path ? this.assetUrl(opt.path) : this.avatarUrl();
            },

            get cosmeticOptions() {
                const type = this.cosmeticType === 'avatar' ? 'avatar' : 'background';
                return (this.cosmetics.options && this.cosmetics.options[type]) || [];
            },

            openCosmetic(kind) {
                this.customizeOpen = false;
                this.cosmeticType = kind === 'avatar' ? 'avatar' : 'bg';
                this.cosmeticOpen = true;
            },

            async applyCosmetic(opt) {
                if (!opt || opt.active) { this.cosmeticOpen = false; return; }
                if (this.cosmeticBusy) return;
                if (opt.locked) {
                    Game.toast('Открывается в Коллекциях: соберите эту косметику на странице /collections', 'error');
                    return;
                }
                this.cosmeticBusy = true;
                try {
                    const type = this.cosmeticType === 'avatar' ? 'avatar' : 'background';
                    const data = await Game.post('/character/set-cosmetic', { type: type, code: opt.code }, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) {
                        this.applyCharacter(data.character);
                        // Мини-карточка в сайдбаре обновляется без перезагрузки
                        Game.applyCosmetics({ type: data.type, code: data.code, path: data.path, ...(data.character && data.character.cosmetics ? {
                            profile_bg: data.character.cosmetics.bg,
                            profile_avatar: data.character.cosmetics.avatar,
                        } : {}) });
                        this.cosmeticOpen = false;
                    }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.cosmeticBusy = false;
                }
            },

            openAllocate(stat) {
                this.allocateStat = stat;
                this.allocateAmount = 1;
                this.customizeOpen = false;
                this.allocateOpen = true;
            },

            async allocate() {
                const amount = Math.max(1, Math.floor(Number(this.allocateAmount) || 0));
                if (amount > this.statPoints) {
                    Game.toast('Недостаточно свободных очков', 'error');
                    return;
                }
                if (this.busy) return;
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/allocate', { stat: this.allocateStat, amount: amount }, 0);
                    if (!data.success) { Game.toast(data.message || 'Не удалось распределить очки', 'error'); return; }
                    this.applyCharacter(data.character);
                    Game.updateState(data.state);
                    this.allocateOpen = false;
                    this.doneOpen = true;
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            openMotto() {
                this.mottoDraft = this.motto;
                this.mottoOpen = true;
            },

            async saveMotto() {
                if (this.busy) return;
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/motto', { motto: this.mottoDraft }, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) { this.applyCharacter(data.character); this.mottoOpen = false; }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            openRename() {
                this.renameDraft = this.name;
                this.customizeOpen = false;
                this.renameOpen = true;
            },

            async rename() {
                if (this.busy) return;
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/rename', { name: this.renameDraft }, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) {
                        this.applyCharacter(data.character);
                        if (data.state) Game.updateState(data.state);
                        this.renameOpen = false;
                    }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            openNumber() {
                this.numberDraft = this.tag;
                this.customizeOpen = false;
                this.numberOpen = true;
            },

            async changeNumber() {
                if (this.busy) return;
                if (!/^\d{4}$/.test(this.numberDraft)) {
                    Game.toast('Номер должен состоять ровно из 4 цифр', 'error');
                    return;
                }
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/number', { number: this.numberDraft }, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) {
                        this.applyCharacter(data.character);
                        if (data.state) Game.updateState(data.state);
                        this.numberOpen = false;
                    }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },
        };
    });
});
</script>

