// Общие хелперы игры (AJAX)
// Отключаем компенсацию скроллбара в SweetAlert2 (иначе фон сдвигается при открытии модалок)
if (window.Swal && Swal.defaults) {
    Swal.defaults.scrollbarPadding = false;
}

(function () {
    // Глобальная задержка между игровыми действиями (анти-спам).
    const COOLDOWN_MS = 3000;
    let lastActionAt = 0;

    // Защита от повторной отправки (isProcessing): пока запрос в процессе,
    // новые вызовы post() игнорируются — исключает гонку при свёртке/
    // разворачивании вкладки, фоновых таймерах и быстрых кликах.
    let isProcessing = false;

    // Актуальный CSRF-токен (читается из мета-тега, обновляется из ответов сервера).
    let csrfRaw = '';

    function csrfToken() {
        const el = document.querySelector('meta[name="csrf-token"]');
        return el ? el.getAttribute('content') : '';
    }

    /** Прочитать токен из мета-тега страницы. */
    function refreshCsrf() {
        const el = document.querySelector('meta[name="csrf-token"]');
        csrfRaw = el ? (el.getAttribute('content') || '') : '';
        return csrfRaw;
    }

    /** Записать свежий токен в мета-тег (из заголовка X-CSRF-TOKEN или поля csrf_hash). */
    function setCsrf(hash) {
        if (!hash) return;
        csrfRaw = hash;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.setAttribute('content', hash);
    }

    async function post(url, data = {}, cooldownMs = COOLDOWN_MS, retry = true) {
        const wait = lastActionAt + cooldownMs - Date.now();
        if (wait > 0) {
            await new Promise((resolve) => setTimeout(resolve, wait));
        }
        lastActionAt = Date.now();

        if (isProcessing) return { _blocked: true };
        isProcessing = true;

        try {
            const fd = new FormData();
            Object.entries(data).forEach(([k, v]) => fd.append(k, v));
            const res = await fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
                body: fd,
            });

            // Сервер всегда шлёт свежий токен в заголовке X-CSRF-TOKEN и/или в поле csrf_hash.
            setCsrf(res.headers.get('X-CSRF-TOKEN'));

            let dataJson;
            try { dataJson = await res.json(); } catch (e) { dataJson = {}; }
            setCsrf(dataJson.csrf_hash);

            // CSRF протух после долгого простоя вкладки — тихо повторяем запрос с новым токеном.
            if (res.status === 403 && retry && dataJson.csrf_hash) {
                return post(url, data, 0, false);
            }

            return dataJson;
        } catch (e) {
            return { success: false, message: 'Ошибка соединения' };
        } finally {
            isProcessing = false;
        }
    }

    async function get(url, retry = true) {
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });

            setCsrf(res.headers.get('X-CSRF-TOKEN'));

            let dataJson;
            try { dataJson = await res.json(); } catch (e) { dataJson = {}; }
            setCsrf(dataJson.csrf_hash);

            if (res.status === 403 && retry && dataJson.csrf_hash) {
                return get(url, false);
            }

            return dataJson;
        } catch (e) {
            return { success: false, message: 'Ошибка соединения' };
        }
    }

    /** Явное обновление токена при возврате на вкладку / фокусе окна. */
    function syncCsrf() {
        return refreshCsrf();
    }

    // Всплывающее сообщение (toast)
    function toast(text, type = 'info') {
        let box = document.getElementById('toast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'toast';
            box.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:9999;max-width:90%;padding:10px 16px;border-radius:10px;font-size:14px;font-weight:600;transition:opacity .3s;box-shadow:0 4px 12px rgba(0,0,0,.4)';
            document.body.appendChild(box);
        }
        const colors = {
            success: ['#065f46', '#d1fae5', '#10b981'],
            error: ['#7f1d1d', '#fee2e2', '#ef4444'],
            info: ['#0c4a6e', '#e0f2fe', '#38bdf8'],
        };
        const c = colors[type] || colors.info;
        box.style.background = c[0];
        box.style.color = c[1];
        box.style.border = '1px solid ' + c[2];
        box.textContent = text;
        box.style.opacity = '1';
        clearTimeout(box._t);
        box._t = setTimeout(() => { box.style.opacity = '0'; }, 3000);
    }

    let prevXp = null;
    let prevLevel = null;
    let xpAnimFrame = null;
    let xpGlowTimer = null;

    function animateXpCounter(el, fromXp, toXp, needed, duration = 650) {
        if (!el) return;
        if (xpAnimFrame) cancelAnimationFrame(xpAnimFrame);
        const start = performance.now();
        const step = (now) => {
            const p = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            const curr = Math.round(fromXp + (toXp - fromXp) * eased);
            el.textContent = curr + ' / ' + needed;
            if (p < 1) {
                xpAnimFrame = requestAnimationFrame(step);
            }
        };
        xpAnimFrame = requestAnimationFrame(step);
    }

    // Сокращение больших чисел: до 999999 включительно — слитно как есть (216573),
    // 1 000 000+ — «млн» (усечение до 2 знаков: 1млн, 1.19млн, 125.55млн),
    // 1 000 000 000+ — «млрд» (усечение до 3 знаков: 1млрд, 1.115млрд).
    // Хвостовые нули отбрасываются сами при приведении числа к строке.
    function formatCurrency(n) {
        const num = Math.floor(Number(n) || 0);
        if (num <= 999999) return String(num);
        if (num <= 999999999) return String(Math.floor((num / 1e6) * 100) / 100) + 'млн';
        return String(Math.floor((num / 1e9) * 1000) / 1000) + 'млрд';
    }

    /**
     * Обновить косметику профиля (фон/аватар) в сайдбаре без перезагрузки.
     * Вызывать после успешного POST /character/set-cosmetic; также
     * принимает полный объект state персонажа (снимает значения из него).
     */
    function applyCosmetics(stateOrData) {
        if (!stateOrData) return;
        const bg     = stateOrData.profile_bg || 'img/bg/default.png';
        const avatar = stateOrData.profile_avatar || 'img/avatars/default.png';

        // Alpine-компонент лейаута: реактивно переключает :style/:src в шапке сайдбара
        const root = document.querySelector('[x-data^="layout("]');
        const layoutComponent = root && window.Alpine ? Alpine.$data(root) : null;
        if (layoutComponent && layoutComponent.st) {
            layoutComponent.st.profileBg = bg;
            layoutComponent.st.profileAvatar = avatar;
        }

        // Фолбэк без Alpine: правим DOM напрямую
        const card = document.querySelector('[data-sidebar-profile-bg]');
        if (card) {
            card.style.backgroundImage = 'linear-gradient(90deg, rgba(15,15,15,0.55) 0%, rgba(15,15,15,0.25) 60%, rgba(15,15,15,0.6) 100%), url("' +
                ('/' + String(bg).replace(/^\/+/, '')) + '")';
            card.style.backgroundSize = 'cover';
            card.style.backgroundPosition = 'center';
        }
        const avatarEl = document.querySelector('[data-sidebar-profile-avatar-img]');
        if (avatarEl) {
            avatarEl.src = '/' + String(avatar).replace(/^\/+/, '');
        }
    }

    /** Обновить цвет никнейма в мини-карточке сайдбара без перезагрузки. */
    function applyNameStyle(style, cls) {
        const root = document.querySelector('[x-data^="layout("]');
        const layoutComponent = root && window.Alpine ? Alpine.$data(root) : null;
        if (layoutComponent && layoutComponent.st) {
            layoutComponent.st.nameStyle = style || '';
            layoutComponent.st.nameClass = cls || '';
        }
    }

    /**
     * Нормализация ответа /game/state в camelCase-снимок для сцен
     * (сцена Путешествия /walk и т.п.). Никаких побочных эффектов —
     * только чтение полей, пришедших от сервера.
     */
    function stateSeed(s) {
        const src = s || {};
        return {
            level: Number(src.level) || 0,
            xp: Number(src.xp) || 0,
            xpNeeded: Number(src.xp_needed) || 0,
            gold: Number(src.gold) || 0,
            hp: Number(src.hp) || 0,
            maxHp: Number(src.max_hp) || 0,
            energy: Number(src.energy) || 0,
            maxEnergy: Number(src.max_energy) || 0,
            attack: Number(src.attack) || 0,
            defense: Number(src.defense) || 0,
            profileBg: src.profile_bg || 'img/bg/default.png',
            profileAvatar: src.profile_avatar || 'img/avatars/default.png',
            nameStyle: src.username_style || '',
            nameClass: src.username_class || '',
        };
    }

    // Обновить статы персонажа на панели по объекту state
    function updateState(s) {
        if (!s) return;
        const setText = (id, val, raw) => {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = val;
            if (raw !== undefined) el.title = raw;
        };
        const setBar = (id, pct) => { const el = document.getElementById(id); if (el) el.style.width = Math.max(0, Math.min(100, pct)) + '%'; };

        const xpEl = document.getElementById('st-xp');
        const xpBar = document.getElementById('bar-xp');

        // Инициализация стартового значения из DOM, если еще не сохранено
        if (prevXp === null && xpEl) {
            const m = xpEl.textContent.match(/^(\d+)/);
            if (m) prevXp = parseInt(m[1], 10);
        }

        const newPct = s.xp_needed ? (s.xp / s.xp_needed * 100) : 0;
        const gainedXp = (prevXp !== null && s.xp > prevXp) || (prevLevel !== null && s.level > prevLevel);

        setText('st-level', s.level);

        if (gainedXp && xpBar) {
            xpBar.classList.add('xp-gaining');
            clearTimeout(xpGlowTimer);
            xpGlowTimer = setTimeout(() => xpBar.classList.remove('xp-gaining'), 750);
            animateXpCounter(xpEl, prevLevel !== null && s.level > prevLevel ? 0 : prevXp, s.xp, s.xp_needed, 650);
        } else {
            setText('st-xp', s.xp + ' / ' + s.xp_needed);
        }

        setBar('bar-xp', newPct);
        prevXp = s.xp;
        prevLevel = s.level;

        setText('st-gold', formatCurrency(s.gold), s.gold);
        if (s.bank !== undefined) setText('st-bank', formatCurrency(s.bank), s.bank);
        if (s.diamonds !== undefined) setText('st-diamonds', formatCurrency(s.diamonds), s.diamonds);
        if (s.profile_bg || s.profile_avatar) applyCosmetics(s);
        window.dispatchEvent(new CustomEvent('character-state', { detail: s }));
        setText('st-hp', s.hp + ' / ' + s.max_hp);
        setBar('bar-hp', s.max_hp ? (s.hp / s.max_hp * 100) : 0);
        setText('st-energy', s.energy);
        setBar('bar-energy', s.max_energy ? (s.energy / s.max_energy * 100) : 0);
        setText('st-attack', s.attack);
        setText('st-defense', s.defense);
        if (s.mining_level !== undefined) {
            const root = document.querySelector('[x-data^="layout("]');
            const component = root && window.Alpine && Alpine.$data(root);
            if (component) component.st.miningLevel = s.mining_level;

    // ------------------------------------------------------------------
    // Игровой чат (виджет в layouts/main.php)
    // ------------------------------------------------------------------
    function chatSegments(message, itemsMeta) {
        const meta = itemsMeta || {};
        const pattern = /(\[item:(\d+)\]|@[A-Za-z0-9а-яА-ЯёЁ_-]{2,20})/gu;
        const out = [];
        let last = 0;
        let shown = 0;
        let m;
        while ((m = pattern.exec(message)) !== null) {
            if (m.index > last) {
                out.push({ type: 'text', text: message.slice(last, m.index) });
            }
            if (m[2] !== undefined) {
                const item = meta[m[2]];
                if (item && shown < 3) {
                    out.push({ type: 'item', meta: item });
                    shown++;
                } else {
                    out.push({ type: 'text', text: m[0] });
                }
            } else {
                out.push({ type: 'mention', text: m[0] });
            }
            last = pattern.lastIndex;
        }
        if (last < message.length) {
            out.push({ type: 'text', text: message.slice(last) });
        }
        return out;
    }

    window.Game = window.Game || {};
    window.Game.chatSegments = chatSegments;

        }

        const walkBtn = document.getElementById('walk-btn');
        if (walkBtn) walkBtn.disabled = (walkBtn.dataset.cooldown === '1') || s.energy < 1;

        const restBlock = document.getElementById('rest-block');
        if (restBlock) restBlock.style.display = (s.hp < s.max_hp) ? '' : 'none';

        const energyTimer = document.getElementById('energy-timer');
        if (energyTimer) {
            energyTimer.textContent = (s.energy >= s.max_energy) ? '🔋 полная' : ('🔋 через ' + s.next_energy_in + ' c');
        }

        const hpTimer = document.getElementById('hp-timer');
        if (hpTimer) {
            hpTimer.textContent = (s.hp >= s.max_hp) ? '' : ('❤️ через ' + (s.hp_next_in || 0) + ' c');
        }
    }

    // Возврат на вкладку после долгого простоя: перечитываем токен из <meta>,
    // чтобы следующий POST не ушёл с устаревшим значением.
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refreshCsrf();
    });
    window.addEventListener('focus', () => refreshCsrf());

    window.Game = {
        csrfToken, refreshCsrf, syncCsrf, setCsrf, post, get, toast, updateState, applyCosmetics, applyNameStyle, stateSeed, COOLDOWN_MS,
        fmt: formatCurrency,
        isImage: (e) => typeof e === 'string' && e.startsWith('/'),
    };
})();

// Фолбэк: если Alpine по какой-то причине не поднялся — показываем приложение
setTimeout(function () { document.body.classList.add('app-ready'); }, 1000);

// Общее состояние лейаута (сайдбар + профиль)
function layout(seed = {}) {
    return {
        // Читаем сохранённое состояние сразу, чтобы первая отрисовка была финальной (без прыжка)
        sidebarCollapsed: localStorage.getItem('sidebarCollapsed') === '1',
        sidebarMobile: false,
        profileOpen: false,
        searchOpen: false,
        statsOpen: localStorage.getItem('statsOpen') === '1',
        currenciesOpen: localStorage.getItem('profileCurrenciesOpen') !== '0',
        attributesOpen: localStorage.getItem('profileAttributesOpen') !== '0',
        // Состояние аккордеонов навигации — живёт в корне, чтобы иконки
        // работали и при свёрнутом сайдбаре (разворачивают его).
        advOpen: localStorage.getItem('advOpen') === '1',
        charOpen: localStorage.getItem('charOpen') === '1',
        gameOpen: localStorage.getItem('gameOpen') === '1',
        ready: false,

        // Живые данные профиля (обновляются с /game/state при каждом открытии меню)
        st: {
            name: seed.name || 'Игрок',
            tag: seed.tag || '0000',
            gender: seed.gender || 'male',
            level: seed.level || 1,
            xp: seed.xp || 0,
            xpPercent: seed.xpPercent || 0,
            xpNeeded: seed.xpNeeded || 0,
            gold: seed.gold || 0,
            bank: seed.bank || 0,
            energy: seed.energy || 0,
            maxEnergy: seed.maxEnergy || 20,
            hp: seed.hp || 0,
            maxHp: seed.maxHp || 50,
            attack: seed.attack || 0,
            defense: seed.defense || 0,
            miningLevel: seed.miningLevel || 1,
            freeStatPoints: seed.freeStatPoints || 0,
            diamonds: seed.diamonds || 0,
            walks: seed.walks || 0,
            kills: seed.kills || 0,
            quests: seed.quests || 0,
            chests: seed.chests || 0,
            userId: seed.userId || 0,
            nextEnergyIn: seed.nextEnergyIn || 0,
            hpNextIn: seed.hpNextIn || 0,
            profileBg: seed.profileBg || 'img/bg/default.png',
            profileAvatar: seed.profileAvatar || 'img/avatars/default.png',
            nameStyle: seed.nameStyle || '',
            nameClass: seed.nameClass || '',
        },

        /** Путь ассета (public/) → URL для <img>/background-image. */
        assetSrc(path) {
            return '/' + String(path || '').replace(/^\/+/, '');
        },

        /** Фон мини-карточки в сайдбаре: мягкий тёмный градиент поверх profile_bg
         *  (левая часть темнее — под аватаром и ником текст остаётся читаемым). */
        sidebarBgStyle() {
            const url = this.assetSrc(this.st.profileBg);
            return 'background-image: linear-gradient(90deg, rgba(15,15,15,0.55) 0%, rgba(15,15,15,0.25) 60%, rgba(15,15,15,0.6) 100%), url(' +
                JSON.stringify(url) + '); background-size: cover; background-position: center;';
        },

        /** Аватар мини-карточки (пиксельный спрайт с фолбэком на базовый). */
        avatarSrc(path) {
            return this.assetSrc(path || this.st.profileAvatar || 'img/avatars/default.png');
        },

        // Форматирование валют в панели профиля (млн/млрд) — единый форматтер из game.js
        fmt(n) {
            return (window.Game && Game.fmt) ? Game.fmt(n) : String(Math.floor(Number(n) || 0));
        },

        init() {
            // Пере-рендер уже прошёл — теперь можно показывать и включать плавные переходы
            this.$nextTick(() => {
                this.ready = true;
                document.body.classList.add('app-ready');
            });
            // Синхронизация класса body для адаптивных правил хедера
            const syncWide = () => {
                document.body.classList.toggle('sidebar-wide', !this.sidebarCollapsed);
            };
            syncWide();
            this.$watch('sidebarCollapsed', syncWide);
            // Поиск: скрыт по умолчанию, открывается по кнопке-лупе
            this.searchOpen = false;
            window.addEventListener('character-state', (event) => this.applyProfileState(event.detail));
            if (this.statsOpen) this.refreshProfile();
            setInterval(() => {
                if (this.st.nextEnergyIn > 0) {
                    this.st.nextEnergyIn--;
                    if (this.st.nextEnergyIn === 0) this.refreshProfile();
                }
            }, 1000);
            // Живой таймер пассивной регенерации HP: +1 HP каждые 180 с
            setInterval(() => {
                if (this.st.hpNextIn > 0) {
                    this.st.hpNextIn--;
                    if (this.st.hpNextIn === 0 && this.st.hp < this.st.maxHp) {
                        this.st.hp = Math.min(this.st.maxHp, this.st.hp + 1);
                        if (this.st.hp < this.st.maxHp) this.st.hpNextIn = 180;
                        this.refreshProfile();
                    }
                }
            }, 1000);
        },

        closeStats() {
            this.statsOpen = false;
            localStorage.setItem('statsOpen', '0');
        },

        toggleStats() {
            this.statsOpen = !this.statsOpen;
            localStorage.setItem('statsOpen', this.statsOpen ? '1' : '0');
            if (this.statsOpen) this.refreshProfile();
        },

        toggleProfileSection(key) {
            if (key !== 'currenciesOpen' && key !== 'attributesOpen') return;
            this[key] = !this[key];
            const storageKey = key === 'currenciesOpen' ? 'profileCurrenciesOpen' : 'profileAttributesOpen';
            localStorage.setItem(storageKey, this[key] ? '1' : '0');
        },

        toggleSidebar() {
            if (window.innerWidth < 768) {
                this.sidebarMobile = !this.sidebarMobile;
            } else {
                this.sidebarCollapsed = !this.sidebarCollapsed;
                localStorage.setItem('sidebarCollapsed', this.sidebarCollapsed ? '1' : '0');
            }
        },

        // Клик по иконке раздела в свёрнутом сайдбаре: разворачиваем панель
        // и открываем нужную секцию. В развёрнутом — обычный аккордеон.
        toggleSection(key) {
            const flag = key + 'Open';

            if (window.innerWidth < 768) {
                this.sidebarMobile = true;
            } else if (this.sidebarCollapsed) {
                this.sidebarCollapsed = false;
                localStorage.setItem('sidebarCollapsed', '0');
                this[flag] = true;
                localStorage.setItem(flag, '1');
                return;
            }

            this[flag] = !this[flag];
            localStorage.setItem(flag, this[flag] ? '1' : '0');
        },

        toggleProfile() {
            this.profileOpen = !this.profileOpen;
            if (this.profileOpen) {
                this.refreshProfile();
            }
        },

        async refreshProfile() {
            try {
                const s = await Game.get('/game/state');
                if (!s || s.level === undefined) return;
                this.applyProfileState(s);
            } catch (e) {
                // Тихо: при ошибке показываем последние известные значения
            }
        },

        applyProfileState(s) {
                if (!s || s.level === undefined) return;
                this.st.level = s.level;
                this.st.xp = s.xp || 0;
                this.st.xpPercent = s.xp_needed ? Math.min(100, Math.round(s.xp / s.xp_needed * 100)) : 0;
                this.st.xpNeeded = s.xp_needed || 0;
                this.st.gold = s.gold;
                this.st.bank = s.bank ?? this.st.bank;
                this.st.energy = s.energy;
                this.st.maxEnergy = s.max_energy;
                this.st.hp = s.hp;
                this.st.maxHp = s.max_hp;
                this.st.attack = s.attack || 0;
                this.st.defense = s.defense || 0;
                this.st.freeStatPoints = s.stat_points || 0;
                this.st.miningLevel = s.mining_level || this.st.miningLevel || 1;
                this.st.diamonds = s.diamonds;
                this.st.walks = s.walks || 0;
                this.st.kills = s.npc_kills || 0;
                this.st.quests = s.quests_done || 0;
                this.st.chests = s.chests_opened || 0;
                this.st.userId = s.user_id || this.st.userId || 0;
                this.st.nextEnergyIn = s.next_energy_in || 0;
                this.st.hpNextIn = s.hp_next_in || 0;
                // Косметика профиля: мини-карточка в сайдбаре обновляется без перезагрузки
                if (s.profile_bg) this.st.profileBg = s.profile_bg;
                if (s.profile_avatar) this.st.profileAvatar = s.profile_avatar;
                if (s.username_style !== undefined) this.st.nameStyle = s.username_style || '';
                if (s.username_class !== undefined) this.st.nameClass = s.username_class || '';
        },
    };
}