/**
 * Global Chat Widget for MMO (Alpine.js)
 */
(function() {
    function parseSegments(rawText, itemsMeta) {
        if (!rawText) return [];
        var meta = itemsMeta || {};
        var tokens = [];
        var regex = /(\[item:(\d+)\])|(@[\w\u0400-\u04FF]+)/g;
        var lastIdx = 0;
        var match;

        while ((match = regex.exec(rawText)) !== null) {
            if (match.index > lastIdx) {
                tokens.push({
                    type: 'text',
                    value: rawText.substring(lastIdx, match.index)
                });
            }
            if (match[1]) {
                var itemId = parseInt(match[2], 10);
                var it = meta[itemId];
                if (it) {
                    tokens.push({
                        type: 'item',
                        id: itemId,
                        item: it
                    });
                } else {
                    tokens.push({
                        type: 'text',
                        value: match[0]
                    });
                }
            } else if (match[3]) {
                tokens.push({
                    type: 'mention',
                    value: match[3]
                });
            }
            lastIdx = regex.lastIndex;
        }

        if (lastIdx < rawText.length) {
            tokens.push({
                type: 'text',
                value: rawText.substring(lastIdx)
            });
        }
        return tokens;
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
            
            // Popovers
            itemPickerOpen: false,
            itemsLoading: false,
            myItems: [],
            itemSearch: '',
            menuOpen: false,

            // Tooltip
            hoveredItem: null,

            init() {
                var saved = localStorage.getItem('chat_open');
                this.open = saved === '1';

                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) {
                        this.stopPolling();
                    } else if (this.open) {
                        this.startPolling();
                    }
                });

                if (this.open) {
                    this.startPolling();
                    this.loadInitial();
                }

                this.$watch('open', (val) => {
                    localStorage.setItem('chat_open', val ? '1' : '0');
                    if (val) {
                        this.unreadCount = 0;
                        this.startPolling();
                        this.loadInitial();
                        this.$nextTick(() => this.scrollToBottom());
                    } else {
                        this.stopPolling();
                        this.itemPickerOpen = false;
                        this.menuOpen = false;
                    }
                });

                this.$watch('channel', () => {
                    this.messages = [];
                    this.lastId = 0;
                    this.loadInitial();
                });
            },

            toggle() {
                this.open = !this.open;
            },

            setChannel(ch) {
                if (ch === 'guild') {
                    if (window.Game && window.Game.toast) {
                        window.Game.toast('Доступно после вступления в гильдию', 'info');
                    }
                    return;
                }
                this.channel = ch;
                this.menuOpen = false;
            },

            channelLabel() {
                if (this.channel === 'trade') return 'Торговля';
                if (this.channel === 'support') return 'Помощь';
                return 'Общий';
            },

            startPolling() {
                this.stopPolling();
                this.pollTimer = setInterval(() => {
                    this.poll();
                }, 2500);
            },

            stopPolling() {
                if (this.pollTimer) {
                    clearInterval(this.pollTimer);
                    this.pollTimer = null;
                }
            },

            async loadInitial() {
                try {
                    var res = await fetch('/chat/messages?channel=' + encodeURIComponent(this.channel) + '&after_id=0', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    if (data && data.success && Array.isArray(data.messages)) {
                        this.messages = data.messages.map(m => {
                            m.segments = parseSegments(m.message, m.items_meta);
                            return m;
                        });
                        this.lastId = data.last_id || (this.messages.length ? this.messages[this.messages.length - 1].id : 0);
                        this.$nextTick(() => this.scrollToBottom());
                    }
                } catch (e) {
                    console.error('Chat load error:', e);
                }
            },

            async poll() {
                if (!this.open || document.hidden) return;
                try {
                    var res = await fetch('/chat/messages?channel=' + encodeURIComponent(this.channel) + '&after_id=' + this.lastId, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    if (data && data.success && Array.isArray(data.messages) && data.messages.length > 0) {
                        var shouldScroll = this.isNearBottom();
                        data.messages.forEach(m => {
                            if (!this.messages.some(existing => existing.id === m.id)) {
                                m.segments = parseSegments(m.message, m.items_meta);
                                this.messages.push(m);
                            }
                        });
                        if (this.messages.length > 50) {
                            this.messages = this.messages.slice(this.messages.length - 50);
                        }
                        this.lastId = data.last_id || (this.messages.length ? this.messages[this.messages.length - 1].id : this.lastId);
                        if (shouldScroll) {
                            this.$nextTick(() => this.scrollToBottom());
                        }
                    }
                } catch (e) {}
            },

            async send() {
                var text = (this.inputText || '').trim();
                if (!text || this.sending) return;

                if (text.length > 280) {
                    if (window.Game && window.Game.toast) {
                        window.Game.toast('Сообщение слишком длинное (макс. 280 симв.)', 'error');
                    }
                    return;
                }

                this.sending = true;
                try {
                    var formData = new FormData();
                    formData.append('channel', this.channel);
                    formData.append('message', text);

                    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
                    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

                    var res = await fetch('/chat/send', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken
                        }
                    });

                    var newCsrf = res.headers.get('X-CSRF-TOKEN');
                    if (newCsrf && csrfMeta) {
                        csrfMeta.setAttribute('content', newCsrf);
                    }

                    var data = await res.json();
                    if (data && data.csrf_hash && csrfMeta) {
                        csrfMeta.setAttribute('content', data.csrf_hash);
                    }

                    if (data && data.success && data.data) {
                        var m = data.data;
                        m.segments = parseSegments(m.message, m.items_meta);
                        if (!this.messages.some(existing => existing.id === m.id)) {
                            this.messages.push(m);
                        }
                        this.lastId = Math.max(this.lastId, m.id);
                        this.inputText = '';
                        this.itemPickerOpen = false;
                        this.$nextTick(() => this.scrollToBottom());
                    } else {
                        var msg = (data && data.message) ? data.message : 'Не удалось отправить сообщение';
                        if (window.Game && window.Game.toast) {
                            window.Game.toast(msg, 'error');
                        } else {
                            alert(msg);
                        }
                    }
                } catch (e) {
                    console.error('Send error:', e);
                } finally {
                    this.sending = false;
                }
            },

            mentionUser(name) {
                if (!name) return;
                var prefix = '@' + name + ' ';
                if (!this.inputText.startsWith(prefix)) {
                    this.inputText = prefix + this.inputText;
                }
                var input = document.getElementById('chat-input-field');
                if (input) input.focus();
            },

            insertItemTag(itemId) {
                var tag = '[item:' + itemId + ']';
                var current = this.inputText || '';
                var matches = (current.match(/\[item:\d+\]/g) || []).length;
                if (matches >= 3) {
                    if (window.Game && window.Game.toast) {
                        window.Game.toast('Максимум 3 предмета в одном сообщении', 'info');
                    }
                    return;
                }
                this.inputText = (current ? current + ' ' : '') + tag + ' ';
                this.itemPickerOpen = false;
                var input = document.getElementById('chat-input-field');
                if (input) input.focus();
            },

            insertEmoji(emoji) {
                this.inputText = (this.inputText || '') + emoji;
                this.menuOpen = false;
                var input = document.getElementById('chat-input-field');
                if (input) input.focus();
            },

            async toggleItemPicker() {
                this.itemPickerOpen = !this.itemPickerOpen;
                this.menuOpen = false;
                if (this.itemPickerOpen && this.myItems.length === 0) {
                    await this.loadMyItems();
                }
            },

            async loadMyItems() {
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

            filteredMyItems() {
                var q = (this.itemSearch || '').trim().toLowerCase();
                if (!q) return this.myItems;
                return this.myItems.filter(it => (it.name || '').toLowerCase().includes(q));
            },

            showItemTooltip(it) {
                this.hoveredItem = it;
            },

            hideItemTooltip() {
                this.hoveredItem = null;
            },

            scrollToBottom() {
                var el = document.getElementById('chat-messages-scroll');
                if (el) el.scrollTop = el.scrollHeight;
            },

            isNearBottom() {
                var el = document.getElementById('chat-messages-scroll');
                if (!el) return true;
                return el.scrollHeight - el.scrollTop - el.clientHeight < 80;
            },

            formatTime(dtStr) {
                if (!dtStr) return '';
                try {
                    var d = new Date(dtStr.replace(' ', 'T'));
                    var h = ('0' + d.getHours()).slice(-2);
                    var m = ('0' + d.getMinutes()).slice(-2);
                    return h + ':' + m;
                } catch (e) {
                    return '';
                }
            },

            rarityBorderClass(rarity) {
                var map = {
                    common: 'border-slate-500/40 text-slate-300 bg-slate-800/40',
                    uncommon: 'border-emerald-500/40 text-emerald-300 bg-emerald-950/40',
                    rare: 'border-sky-500/40 text-sky-300 bg-sky-950/40',
                    elite: 'border-indigo-500/40 text-indigo-300 bg-indigo-950/40',
                    epic: 'border-purple-500/40 text-purple-300 bg-purple-950/40',
                    legendary: 'border-amber-500/40 text-amber-300 bg-amber-950/40',
                    celestial: 'border-rose-500/40 text-rose-300 bg-rose-950/40',
                    exotic: 'border-teal-400/50 text-teal-200 bg-teal-950/40',
                    mythic: 'border-orange-500/50 text-orange-200 bg-orange-950/40',
                    ancient: 'border-red-600/50 text-red-200 bg-red-950/40'
                };
                return map[rarity] || map.common;
            },

            rarityTextClass(rarity) {
                var map = {
                    common: 'text-slate-300',
                    uncommon: 'text-emerald-400',
                    rare: 'text-sky-400',
                    elite: 'text-indigo-400',
                    epic: 'text-purple-400',
                    legendary: 'text-amber-400',
                    celestial: 'text-rose-400',
                    exotic: 'text-teal-300',
                    mythic: 'text-orange-400',
                    ancient: 'text-red-400'
                };
                return map[rarity] || map.common;
            }
        };
    }

    document.addEventListener('alpine:init', () => {
        Alpine.data('chatWidget', chatWidget);
    });
})();