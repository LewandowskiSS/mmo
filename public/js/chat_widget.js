/**
 * Global Chat Widget for MMO (Alpine.js)
 *
 * Инлайн-предметы без hover-тултипов, модалка осмотра предмета (/chat/item/{id}),
 * карточка игрока и сообщения по «⋮» (/chat/player/{id}), локальный чёрный список,
 * жалобы (/chat/report) и логическое удаление (/chat/message/{id}/delete).
 */
(function () {
    function parseSegments(rawText, itemsMeta) {
        if (!rawText) return [];
        var meta = itemsMeta || {};
        var tokens = [];
        var regex = /(\[item:(\d+)\])|(@[\w\u0400-\u04FF]+)/g;
        var lastIdx = 0;
        var match;

        while ((match = regex.exec(rawText)) !== null) {
            if (match.index > lastIdx) {
                tokens.push({ type: 'text', value: rawText.substring(lastIdx, match.index) });
            }
            if (match[1]) {
                var itemId = parseInt(match[2], 10);
                var it = meta[itemId];
                if (it) {
                    tokens.push({ type: 'item', id: itemId, item: it });
                } else {
                    tokens.push({ type: 'text', value: match[0] });
                }
            } else if (match[3]) {
                tokens.push({ type: 'mention', value: match[3] });
            }
            lastIdx = regex.lastIndex;
        }

        if (lastIdx < rawText.length) {
            tokens.push({ type: 'text', value: rawText.substring(lastIdx) });
        }

        return tokens;
    }

    function assetUrl(path) {
        if (!path) return '/img/misc/bag.png';
        if (/^https?:\/\//i.test(path)) return path;
        return '/' + String(path).replace(/^\/+/, '');
    }

    function toast(text, type) {
        if (window.Game && window.Game.toast) {
            window.Game.toast(text, type || 'info');
        } else {
            alert(text);
        }
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function syncCsrf(data, headers) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (!meta) return;
        var token = (headers && headers.get('X-CSRF-TOKEN')) || (data && data.csrf_hash);
        if (token) meta.setAttribute('content', token);
    }

    function chatWidget() {
        return {
            open: false,
            channel: 'global',
            messages: [],
            lastId: 0,
            inputText: '',
            sending: false,
            pollTimer: null,
            unreadCount: 0,

            // поповеры панели
            itemPickerOpen: false,
            itemsLoading: false,
            myItems: [],
            itemSearch: '',
            menuOpen: false,

            // модалка предмета
            itemModalOpen: false,
            itemLoading: false,
            itemModal: { item: null },

            // модалка игрока
            playerModalOpen: false,
            playerLoading: false,
            playerModal: {},
            activeMessage: null,

            // локальный игнор
            blockedIds: [],

            init: function () {
                this.open = localStorage.getItem('chat_open') === '1';
                this.blockedIds = this.loadBlocked();

                document.addEventListener('visibilitychange', function () {
                    if (document.hidden) {
                        this.stopPolling();
                    } else if (this.open) {
                        this.startPolling();
                    }
                }.bind(this));

                if (this.open) {
                    this.startPolling();
                    this.loadInitial();
                }

                this.$watch('open', function (val) {
                    localStorage.setItem('chat_open', val ? '1' : '0');
                    if (val) {
                        this.unreadCount = 0;
                        this.startPolling();
                        this.loadInitial();
                        this.$nextTick(this.scrollToBottom.bind(this));
                    } else {
                        this.stopPolling();
                        this.itemPickerOpen = false;
                        this.menuOpen = false;
                    }
                }.bind(this));

                this.$watch('channel', function () {
                    this.messages = [];
                    this.lastId = 0;
                    this.loadInitial();
                }.bind(this));
            },

            asset: assetUrl,

            toggle: function () {
                this.open = !this.open;
            },

            setChannel: function (ch) {
                if (ch === 'guild') {
                    toast('Доступно после вступления в гильдию', 'info');
                    return;
                }
                this.channel = ch;
                this.menuOpen = false;
            },

            channelLabel: function () {
                if (this.channel === 'trade') return 'Торговля';
                if (this.channel === 'support') return 'Помощь';
                return 'Общий';
            },

            // ---------- Игнор ----------

            loadBlocked: function () {
                try {
                    var raw = JSON.parse(localStorage.getItem('chat_blocked') || '[]');
                    return Array.isArray(raw) ? raw.map(Number).filter(Boolean) : [];
                } catch (e) {
                    return [];
                }
            },

            saveBlocked: function () {
                localStorage.setItem('chat_blocked', JSON.stringify(this.blockedIds));
            },

            visibleMessages: function () {
                if (!this.blockedIds.length) return this.messages;
                var blocked = this.blockedIds;
                return this.messages.filter(function (m) {
                    return blocked.indexOf(Number(m.character_id)) === -1;
                });
            },

            toggleBlockPlayer: function (id) {
                var num = Number(id);
                if (!num) return;
                var idx = this.blockedIds.indexOf(num);
                if (idx >= 0) {
                    this.blockedIds.splice(idx, 1);
                    toast('Игрок разблокирован', 'success');
                } else {
                    this.blockedIds.push(num);
                    toast('Игрок скрыт из чата', 'success');
                }
                this.saveBlocked();
            },

            // ---------- Поллинг ----------

            startPolling: function () {
                this.stopPolling();
                this.pollTimer = setInterval(this.poll.bind(this), 2500);
            },

            stopPolling: function () {
                if (this.pollTimer) {
                    clearInterval(this.pollTimer);
                    this.pollTimer = null;
                }
            },

            loadInitial: async function () {
                try {
                    var res = await fetch('/chat/messages?channel=' + encodeURIComponent(this.channel) + '&after_id=0', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    if (data && data.success && Array.isArray(data.messages)) {
                        this.messages = data.messages.map(function (m) {
                            m.segments = parseSegments(m.message, m.items_meta);
                            return m;
                        });
                        this.lastId = data.last_id || (this.messages.length ? this.messages[this.messages.length - 1].id : 0);
                        this.$nextTick(this.scrollToBottom.bind(this));
                    }
                } catch (e) {
                    console.error('Chat load error:', e);
                }
            },

            poll: async function () {
                if (!this.open || document.hidden) return;
                try {
                    var res = await fetch('/chat/messages?channel=' + encodeURIComponent(this.channel) + '&after_id=' + this.lastId, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    if (data && data.success && Array.isArray(data.messages) && data.messages.length > 0) {
                        var shouldScroll = this.isNearBottom();
                        var self = this;
                        data.messages.forEach(function (m) {
                            if (!self.messages.some(function (existing) { return existing.id === m.id; })) {
                                m.segments = parseSegments(m.message, m.items_meta);
                                self.messages.push(m);
                            }
                        });
                        if (this.messages.length > 50) {
                            this.messages = this.messages.slice(this.messages.length - 50);
                        }
                        this.lastId = data.last_id || (this.messages.length ? this.messages[this.messages.length - 1].id : this.lastId);
                        if (shouldScroll) this.$nextTick(this.scrollToBottom.bind(this));
                    }
                } catch (e) { /* тихо */ }
            },

            send: async function () {
                var text = (this.inputText || '').trim();
                if (!text || this.sending) return;
                if (text.length > 280) {
                    toast('Сообщение слишком длинное (макс. 280 симв.)', 'error');
                    return;
                }

                this.sending = true;
                try {
                    var formData = new FormData();
                    formData.append('channel', this.channel);
                    formData.append('message', text);

                    var res = await fetch('/chat/send', {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() }
                    });

                    var data = await res.json();
                    syncCsrf(data, res.headers);

                    if (data && data.success && data.data) {
                        var m = data.data;
                        m.segments = parseSegments(m.message, m.items_meta);
                        var self = this;
                        if (!this.messages.some(function (existing) { return existing.id === m.id; })) {
                            this.messages.push(m);
                        }
                        this.lastId = Math.max(this.lastId, m.id);
                        this.inputText = '';
                        this.itemPickerOpen = false;
                        this.$nextTick(this.scrollToBottom.bind(this));
                    } else {
                        toast((data && data.message) ? data.message : 'Не удалось отправить сообщение', 'error');
                    }
                } catch (e) {
                    console.error('Send error:', e);
                } finally {
                    this.sending = false;
                }
            },

            // ---------- Ввод ----------

            focusInput: function () {
                var input = document.getElementById('chat-input-field');
                if (input) input.focus();
            },

            mentionUser: function (name) {
                if (!name) return;
                var prefix = '@' + name + ' ';
                if (this.inputText.indexOf(prefix) !== 0) {
                    this.inputText = prefix + this.inputText;
                }
                this.focusInput();
            },

            insertItemTag: function (itemId) {
                var tag = '[item:' + itemId + ']';
                var current = this.inputText || '';
                var matches = (current.match(/\[item:\d+\]/g) || []).length;
                if (matches >= 3) {
                    toast('Максимум 3 предмета в одном сообщении', 'info');
                    return;
                }
                this.inputText = (current ? current + ' ' : '') + tag + ' ';
                this.itemPickerOpen = false;
                this.focusInput();
            },

            insertEmoji: function (emoji) {
                this.inputText = (this.inputText || '') + emoji;
                this.menuOpen = false;
                this.focusInput();
            },

            toggleItemPicker: async function () {
                this.itemPickerOpen = !this.itemPickerOpen;
                this.menuOpen = false;
                if (this.itemPickerOpen && this.myItems.length === 0) {
                    await this.loadMyItems();
                }
            },

            loadMyItems: async function () {
                this.itemsLoading = true;
                try {
                    var res = await fetch('/chat/my-items', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    if (data && data.success && Array.isArray(data.items)) {
                        this.myItems = data.items;
                    }
                } catch (e) {
                    console.error('My items error:', e);
                } finally {
                    this.itemsLoading = false;
                }
            },

            filteredMyItems: function () {
                var q = (this.itemSearch || '').trim().toLowerCase();
                if (!q) return this.myItems;
                return this.myItems.filter(function (it) {
                    return (it.name || '').toLowerCase().indexOf(q) !== -1;
                });
            },

            // ---------- Модалка предмета ----------

            openItem: async function (itemId) {
                if (!itemId) return;
                this.playerModalOpen = false;
                this.itemModal = { item: null };
                this.itemModalOpen = true;
                this.itemLoading = true;

                try {
                    var res = await fetch('/chat/item/' + encodeURIComponent(itemId), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    var data = await res.json();
                    if (data && data.success && data.card) {
                        this.itemModal = { item: data.card };
                    } else {
                        toast((data && data.message) || 'Предмет не найден', 'error');
                        this.itemModalOpen = false;
                    }
                } catch (e) {
                    console.error('Item card error:', e);
                    this.itemModalOpen = false;
                } finally {
                    this.itemLoading = false;
                }
            },

            closeItemModal: function () {
                this.itemModalOpen = false;
                this.itemModal = { item: null };
            },

            copyItemTag: function (itemId) {
                var tag = '[item:' + itemId + ']';
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(tag).then(function () {
                        toast('Тег скопирован: ' + tag, 'success');
                    }).catch(function () {
                        toast(tag, 'info');
                    });
                } else {
                    toast(tag, 'info');
                }
            },

            // ---------- Карточка игрока ----------

            openPlayer: async function (playerId) {
                if (!playerId) return;
                this.itemModalOpen = false;
                this.playerModal = {};
                this.playerModalOpen = true;
                this.playerLoading = true;
                this.activeMessage = null;

                try {
                    var res = await fetch('/chat/player/' + encodeURIComponent(playerId), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    var data = await res.json();
                    if (data && data.success && data.player) {
                        this.playerModal = data.player;
                    } else {
                        toast((data && data.message) || 'Игрок не найден', 'error');
                        this.playerModalOpen = false;
                    }
                } catch (e) {
                    console.error('Player card error:', e);
                    this.playerModalOpen = false;
                } finally {
                    this.playerLoading = false;
                }
            },

            /** «⋮» у сообщения: карточка автора + действия над сообщением. */
            openMessageMenu: async function (message) {
                if (!message) return;
                await this.openPlayer(message.character_id);
                this.activeMessage = message;
            },

            closePlayerModal: function () {
                this.playerModalOpen = false;
                this.playerModal = {};
                this.activeMessage = null;
            },

            closeOverlays: function () {
                this.itemPickerOpen = false;
                this.menuOpen = false;
                this.closeItemModal();
                this.closePlayerModal();
            },

            openProfile: function () {
                var url = (this.playerModal && this.playerModal.profile_url) || '';
                if (url) window.location.href = url;
            },

            playerCanDelete: function () {
                return !!(this.activeMessage && this.activeMessage.can_delete);
            },

            // ---------- Жалоба / удаление ----------

            reportPlayerMessage: async function () {
                if (!this.activeMessage) {
                    toast('Выберите сообщение для жалобы', 'info');
                    return;
                }
                var messageId = this.activeMessage.id;
                try {
                    var formData = new FormData();
                    formData.append('message_id', messageId);
                    formData.append('reason', 'other');

                    var res = await fetch('/chat/report', {
                        method: 'POST',
                        body: formData,
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() }
                    });
                    var data = await res.json();
                    syncCsrf(data, res.headers);
                    toast((data && data.message) || 'Жалоба отправлена', (data && data.success) ? 'success' : 'error');
                } catch (e) {
                    console.error('Report error:', e);
                }
            },

            deletePlayerMessage: async function () {
                if (!this.activeMessage) return;
                if (!this.playerCanDelete()) {
                    toast('Удалять можно только свои сообщения', 'error');
                    return;
                }
                var messageId = this.activeMessage.id;
                var self = this;
                try {
                    var res = await fetch('/chat/message/' + encodeURIComponent(messageId) + '/delete', {
                        method: 'POST',
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfToken() }
                    });
                    var data = await res.json();
                    syncCsrf(data, res.headers);
                    if (data && data.success) {
                        this.messages = this.messages.filter(function (m) {
                            return Number(m.id) !== Number(messageId);
                        });
                        toast(data.message || 'Сообщение удалено', 'success');
                    } else {
                        toast((data && data.message) || 'Не удалось удалить сообщение', 'error');
                    }
                } catch (e) {
                    console.error('Delete error:', e);
                }
            },

            // ---------- Утилиты ----------

            scrollToBottom: function () {
                var el = document.getElementById('chat-messages-scroll');
                if (el) el.scrollTop = el.scrollHeight;
            },

            isNearBottom: function () {
                var el = document.getElementById('chat-messages-scroll');
                if (!el) return true;
                return el.scrollHeight - el.scrollTop - el.clientHeight < 80;
            },

            formatTime: function (dtStr) {
                if (!dtStr) return '';
                try {
                    var d = new Date(dtStr.replace(' ', 'T'));
                    var h = ('0' + d.getHours()).slice(-2);
                    var m = ('0' + d.getMinutes()).slice(-2);
                    return h + ':' + m;
                } catch (e) {
                    return '';
                }
            }
        };
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('chatWidget', chatWidget);
    });
})();
