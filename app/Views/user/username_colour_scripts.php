<script>
window.__UNCOLOUR_SEED__ = <?= (string) $seed ?>;
document.addEventListener('alpine:init', () => {
    Alpine.data('usernameColourPage', () => {
        const seed = window.__UNCOLOUR_SEED__ || {};
        return {
            id: seed.id || 0,
            name: seed.name || 'Игрок',
            tag: seed.tag || '0000',
            diamonds: seed.diamonds || 0,
            colours: seed.colours || [],
            activeId: seed.active ? seed.active.id : null,
            activeStyle: seed.active ? (seed.active.style || '') : '',
            activeClass: seed.active ? (seed.active.class || 'text-emerald-400') : 'text-emerald-400',
            prices: seed.prices || { solid: 100, gradient: 150, animated: 250, preset: 200 },
            presets: seed.presets || [],
            minColors: 2,
            maxColors: 5,
            busy: false,
            createOpen: false,

            types: [
                { key: 'solid', label: 'Сплошной цвет', price: (seed.prices && seed.prices.solid) || 100 },
                { key: 'gradient', label: 'Градиент', price: (seed.prices && seed.prices.gradient) || 150 },
                { key: 'animated', label: 'Анимированный градиент', price: (seed.prices && seed.prices.animated) || 250 },
                { key: 'preset', label: 'Анимация редкости', price: (seed.prices && seed.prices.preset) || 200 },
            ],

            form: {
                styleType: 'solid',
                presetCode: (seed.presets && seed.presets[0] && seed.presets[0].code) || 'exotic',
                angle: 90,
                colors: ['#f8b896', '#a855f7'],
            },

            init() {},

            setType(key) {
                this.form.styleType = key;
                if (key === 'solid' && this.form.colors.length > 1) {
                    this.form.colors = [this.form.colors[0]];
                }
                if (key !== 'solid' && this.form.colors.length < 2) {
                    this.form.colors = ['#f8b896', '#a855f7'];
                }
            },

            addColor() {
                if (this.form.colors.length >= this.maxColors) return;
                this.form.colors.push('#38bdf8');
            },

            removeColor(idx) {
                if (this.form.colors.length <= this.minColors) return;
                this.form.colors.splice(idx, 1);
            },

            openCreate() {
                this.createOpen = true;
            },

            typeLabel(c) {
                const map = { solid: 'Сплошной', gradient: 'Градиент', animated: 'Анимированный градиент', preset: 'Пресет' };
                if (c.style_type === 'preset') {
                    const p = this.presets.find((x) => x.code === c.preset_code);
                    return 'Пресет: ' + (p ? p.label : c.preset_code);
                }
                return map[c.style_type] || c.style_type;
            },

            applyActiveFromResponse(data) {
                if (data.colours) this.colours = data.colours;
                if (data.active_id !== undefined) this.activeId = data.active_id;
                const act = (this.colours || []).find((c) => c.id === this.activeId);
                this.activeStyle = act ? (act.style || '') : '';
                this.activeClass = act ? (act.class || '') : 'text-emerald-400';
                if (data.diamonds !== undefined) this.diamonds = data.diamonds;
                // Сайдбар без перезагрузки
                if (window.Game && Game.applyNameStyle) {
                    Game.applyNameStyle(this.activeStyle, this.activeClass);
                }
                if (data.state && window.Game) Game.updateState(data.state);
            },

            async create() {
                if (this.busy) return;
                if (this.diamonds < this.currentPrice) { Game.toast('Недостаточно изумрудов', 'error'); return; }
                this.busy = true;
                try {
                    const payload = {
                        style_type: this.form.styleType,
                        preset_code: this.form.presetCode,
                        angle: this.form.angle,
                        colors: JSON.stringify(this.form.colors),
                    };
                    const data = await Game.post('/user/character/username-colour/create', payload, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) {
                        if (data.name) this.name = data.name;
                        this.applyActiveFromResponse(data);
                        this.createOpen = false;
                    }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            async equip(c) {
                if (this.busy || c.id === this.activeId) return;
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/username-colour/' + c.id, {}, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) this.applyActiveFromResponse(data);
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            async remove(c) {
                if (this.busy) return;
                const ok = (window.Swal)
                    ? (await Swal.fire({ title: 'Удалить стиль?', text: 'Это действие необратимо.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Удалить', cancelButtonText: 'Отмена' })).isConfirmed
                    : confirm('Удалить стиль?');
                if (!ok) return;
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/username-colour/' + c.id + '/delete', {}, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) this.applyActiveFromResponse(data);
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            async reset() {
                if (this.busy) return;
                this.busy = true;
                try {
                    const data = await Game.post('/user/character/username-colour/reset', {}, 0);
                    Game.toast(data.message || 'Готово', data.success ? 'success' : 'error');
                    if (data.success) {
                        data.active_id = null;
                        this.applyActiveFromResponse(data);
                        if (window.Game && Game.applyNameStyle) Game.applyNameStyle('', '');
                    }
                } catch (e) {
                    Game.toast('Ошибка соединения', 'error');
                } finally {
                    this.busy = false;
                }
            },

            get nameLabel() {
                return this.name + '#' + this.tag;
            },

            get currentPrice() {
                return this.prices[this.form.styleType] || 0;
            },

            fmt(n) {
                return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0));
            },

            /* Превью: те же правила, что и на сервере (с фильтром яркости) */
            luma(hex) {
                hex = String(hex || '').replace('#', '');
                if (hex.length !== 6) return 0;
                const ch = [];
                for (let i = 0; i < 6; i += 2) {
                    let v = parseInt(hex.substr(i, 2), 16) / 255;
                    ch.push(v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4));
                }
                return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
            },
            isVisible(hex) {
                return /^#[0-9a-fA-F]{6}$/.test(hex) && this.luma(hex) >= 0.08;
            },

            get previewStyle() {
                const f = this.form;
                if (f.styleType === 'preset') return '';
                const colors = f.colors.filter((c) => this.isVisible(c));
                if (f.styleType === 'solid') {
                    const c = f.colors[0];
                    return this.isVisible(c) ? ('color: ' + c + ';') : '';
                }
                if (colors.length < 2) return '';
                let css = 'background: linear-gradient(' + f.angle + 'deg, ' + colors.join(', ') + ');' +
                    ' -webkit-background-clip: text; background-clip: text;' +
                    ' -webkit-text-fill-color: transparent; color: transparent;';
                if (f.styleType === 'animated') {
                    css += ' background-size: 400% auto; animation: username-gradient 5s ease-in-out infinite alternate;';
                }
                return css;
            },

            get previewClass() {
                if (this.form.styleType === 'preset') {
                    const p = this.presets.find((x) => x.code === this.form.presetCode);
                    return p ? p.class : '';
                }
                return '';
            },
        };
    });
});
</script>