(function () {
    "use strict";

    function debounce(fn, wait) {
        var timer = null;
        return function () {
            var args = arguments;
            clearTimeout(timer);
            timer = setTimeout(function () {
                fn.apply(null, args);
            }, wait);
        };
    }

    function throttle(fn, limit) {
        var inThrottle;
        return function() {
            var args = arguments;
            var context = this;
            if (!inThrottle) {
                fn.apply(context, args);
                inThrottle = true;
                setTimeout(function() { return inThrottle = false; }, limit);
            }
        };
    }

    function escapeHtml(text) {
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return String(text || "").replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    function fetchJson(url, options) {
        return window.publicFetchJson(url, options);
    }

    function toast(message, type) {
        if (type === 'success') return;
        window.showToast(message, type || "info");
    }

    function normalizedPresence(thread) {
        var rawOnline = thread ? thread.with_user_is_online : false;
        var isOnline = rawOnline === true || rawOnline === 1 || rawOnline === "1";

        return {
            isOnline: isOnline,
            label: isOnline ? "Çevrimiçi" : "Çevrimdışı"
        };
    }

    function updatePresenceIndicator(indicator, thread) {
        if (!indicator) return;

        var presence = normalizedPresence(thread);
        var presenceUserId = Number(thread && thread.with_user_id || indicator.getAttribute("data-presence-user-id") || 0);
        var realtimeState = window.publicTopbarRealtime && typeof window.publicTopbarRealtime.getPresenceState === "function"
            ? window.publicTopbarRealtime.getPresenceState(presenceUserId)
            : null;
        if (realtimeState && window.publicPresenceUI && typeof window.publicPresenceUI.apply === "function") {
            window.publicPresenceUI.apply(indicator, realtimeState);
            return;
        }

        var isVisible = !thread || !Object.prototype.hasOwnProperty.call(thread, "with_user_presence_visible") || !!thread.with_user_presence_visible;
        indicator.hidden = !isVisible;
        if (!isVisible) return;
        indicator.classList.toggle("is-online", presence.isOnline);
        indicator.classList.toggle("is-offline", !presence.isOnline);
        indicator.setAttribute("aria-label", presence.label);
        indicator.removeAttribute("title");
        indicator.setAttribute("data-presence-tooltip", presence.label);
        indicator.setAttribute("data-presence-label", presence.label);
    }

    function postSilently(url, body) {
        return fetchJson(url, {
            method: "POST",
            body: body,
            notifyError: false
        }).catch(function () {});
    }

    function createSearchItem(user, onSelect) {
        var button = document.createElement("button");
        button.type = "button";
        button.className = "messages-search-item";
        button.setAttribute("data-user-id", String(user.id || 0));

        var avatar = document.createElement("img");
        avatar.src = user.avatar || "";
        avatar.alt = user.name || "Kullanici";
        avatar.width = 30;
        avatar.height = 30;
        avatar.loading = "lazy";
        avatar.setAttribute("data-ui-avatar-img", "");

        var name = document.createElement("span");
        name.textContent = user.name || "Kullanici";

        button.appendChild(avatar);
        button.appendChild(name);
        button.addEventListener("click", function () {
            onSelect(user);
        });

        return button;
    }

    function initMessagesPage(root) {
        if (!root || root.dataset.messagesPageReady === "1") {
            return;
        }
        root.dataset.messagesPageReady = "1";

        var apiUrl = root.getAttribute("data-messages-api-url") || "";
        var messagesUrl = root.getAttribute("data-messages-url") || window.location.pathname;
        var activeThreadId = Number(root.getAttribute("data-active-thread-id") || 0);
        var currentUserId = Number(root.getAttribute("data-current-user-id") || 0);
        var csrfToken = root.getAttribute("data-messages-csrf") || "";

        var chatModal = document.getElementById("newChatModal");
        var startForm = chatModal ? chatModal.querySelector("[data-messages-start-form]") : null;
        var searchInput = chatModal ? chatModal.querySelector("[data-messages-user-search]") : null;
        var targetInput = chatModal ? chatModal.querySelector("[data-messages-target-user-id]") : null;
        var results = chatModal ? chatModal.querySelector("[data-messages-search-results]") : null;
        var stream = root.querySelector("[data-messages-stream]");
        var sendForm = root.querySelector("[data-messages-send-form]");
        var composerTextarea = root.querySelector(".messages-composer-textarea");
        var bulkActions = root.querySelector("[data-messages-bulk-actions]");
        var bulkToggle = root.querySelector("[data-messages-bulk-toggle]");
        var bulkControls = root.querySelector("[data-messages-bulk-controls]");
        var selectAllThreads = root.querySelector("[data-messages-select-all]");
        var bulkDelete = root.querySelector("[data-messages-bulk-delete]");
        var selectedCount = root.querySelector("[data-messages-bulk-count]");
        var selectedThreads = new Set();
        var selectingThreads = false;
        var bulkPending = false;

        // UI State
        var threadMessages = [];
        var activeThreadData = null;
        var historyLoading = false;
        var historyExhausted = false;
        var pendingThreadDeletes = {};
        var threadVersion = 0;
        var inboxVersion = 0;
        var sendingMessage = false;
        var userSearchVersion = 0;
        var lastRenderedStreamMarkup = null;
        var conversationWasShown = false;
        var peerTypingTimer = null;

        function isConversationVisible() {
            return activeThreadId > 0 && !document.hidden && !(window.matchMedia('(max-width: 760px)').matches && root.getAttribute('data-messages-view') === 'inbox');
        }

        var workspace = root.querySelector('.messages-workspace');
        function fitWorkspace() {
            if (!workspace) return;
            var viewport = window.visualViewport;
            var bottom = viewport ? viewport.height + viewport.offsetTop : window.innerHeight;
            var available = Math.max(280, Math.floor(bottom - workspace.getBoundingClientRect().top - 16));
            workspace.style.setProperty('--messages-available-height', available + 'px');
            if (stream && isConversationVisible() && !conversationWasShown) {
                stream.scrollTop = stream.scrollHeight;
                conversationWasShown = true;
            }
        }
        window.requestAnimationFrame(fitWorkspace);
        window.addEventListener('resize', debounce(fitWorkspace, 80));
        if (window.visualViewport) window.visualViewport.addEventListener('resize', debounce(fitWorkspace, 80));
        if (document.fonts) document.fonts.ready.then(fitWorkspace);

        function setMobileView(view) {
            var firstReveal = view === 'chat' && !conversationWasShown;
            root.setAttribute('data-messages-view', view);
            fitWorkspace();
            if (view === 'chat') pollThread(firstReveal);
            else sendStopTyping();
            pollInbox();
        }
        var requestedConversation = new URLSearchParams(window.location.search);
        if (activeThreadId > 0 && (requestedConversation.has('thread') || requestedConversation.has('with'))) {
            root.setAttribute('data-messages-view', 'chat');
        }
        var backButton = root.querySelector('[data-messages-back]');
        if (backButton) backButton.addEventListener('click', function () {
            setMobileView('inbox');
            var selected = root.querySelector('.messages-thread-item.is-active');
            if (selected) selected.focus({ preventScroll: true });
        });
        root.addEventListener('click', function (event) {
            var link = event.target.closest('.messages-thread-item');
            if (!link || !window.matchMedia('(max-width: 760px)').matches || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            var row = link.closest('[data-thread-id]');
            if (!row || Number(row.getAttribute('data-thread-id')) !== activeThreadId) return;
            event.preventDefault();
            setMobileView('chat');
            var heading = root.querySelector('.messages-panel-head');
            if (heading) heading.focus({ preventScroll: true });
        });

        if (stream) {
            stream.scrollTop = stream.scrollHeight;
        }

        // ==========================================
        // Modal & Search
        // ==========================================
        function clearResults() {
            if(results) {
                results.innerHTML = "";
                results.hidden = true;
            }
        }

        function clearSearchInvalid() {
            if(searchInput) {
                searchInput.classList.remove("is-invalid");
                searchInput.removeAttribute("aria-invalid");
            }
        }

        function setSelectedUser(user) {
            userSearchVersion++;
            var userId = Number(user && user.id ? user.id : 0);
            targetInput.value = userId > 0 ? String(userId) : "";
            searchInput.value = user && user.name ? String(user.name) : "";
            clearSearchInvalid();
            clearResults();
        }

        function renderResults(users) {
            results.innerHTML = "";
            if (!Array.isArray(users) || users.length === 0) {
                var empty = document.createElement("div");
                empty.className = "messages-search-empty";
                empty.textContent = "Kullanıcı bulunamadı.";
                results.appendChild(empty);
                results.hidden = false;
                return;
            }

            users.forEach(function (user) {
                results.appendChild(createSearchItem(user, setSelectedUser));
            });
            results.hidden = false;
        }

        function fetchUsers(query, version) {
            if (version !== userSearchVersion) return;
            var value = String(query || "").trim();
            if (value.length < 2) {
                clearResults();
                return;
            }

            var url = new URL(apiUrl, window.location.origin);
            url.searchParams.set("action", "search");
            url.searchParams.set("q", value);
            url.searchParams.set("limit", "8");

            fetchJson(url.toString(), {
                headers: { "X-Requested-With": "XMLHttpRequest" }
            })
            .then(function (data) {
                if (version !== userSearchVersion) return;
                var users = Array.isArray(data.users) ? data.users : [];
                renderResults(users);
            })
            .catch(function () { if (version === userSearchVersion) clearResults(); });
        }

        if (searchInput && results && targetInput) {
            var searchUsers = debounce(fetchUsers, 180);
            searchInput.addEventListener("input", function () {
                userSearchVersion++;
                targetInput.value = "";
                clearSearchInvalid();
                clearResults();
                searchUsers(searchInput.value, userSearchVersion);
            });

            searchInput.addEventListener("focus", function () {
                if (results.innerHTML.trim() !== "") {
                    results.hidden = false;
                }
            });

            document.addEventListener("click", function (event) {
                if (results && !results.contains(event.target) && event.target !== searchInput) {
                    results.hidden = true;
                }
            });

            if (startForm) {
                startForm.addEventListener("submit", function (event) {
                    var userId = Number(targetInput.value || 0);
                    if (userId > 0) return;
                    event.preventDefault();
                    searchInput.classList.add("is-invalid");
                    searchInput.setAttribute("aria-invalid", "true");
                    toast("Lütfen listeden bir kullanıcı seçin.", "warning");
                    searchInput.focus();
                });
            }
        }

        var newChatBtn = root.querySelector("[data-messages-new-chat-toggle]");
        if (newChatBtn && chatModal) {
            var resetChatModal = function () {
                userSearchVersion++;
                clearSearchInvalid();
                if (targetInput) targetInput.value = "";
                if (searchInput) searchInput.value = "";
                var bodyText = startForm ? startForm.querySelector("textarea") : null;
                if (bodyText) bodyText.value = "";
                clearResults();
                chatModal.querySelector('[data-messages-retry-error]')?.remove();
            };

            var openChatModal = function () {
                window.TMUI.openDialog(chatModal, {
                    bodyClass: 'ui-modal-open',
                    returnFocus: newChatBtn.getClientRects().length ? newChatBtn : backButton || newChatBtn,
                    initialFocus: '[data-messages-user-search]',
                    onClose: resetChatModal
                });
                // The shared dialog focuses its first control; this flow starts at recipient search.
                window.setTimeout(function () {
                    if (searchInput && !chatModal.hidden) searchInput.focus({ preventScroll: true });
                }, 0);
            };

            newChatBtn.addEventListener("click", openChatModal);
            if (chatModal.hasAttribute('data-messages-retry')) {
                chatModal.removeAttribute('data-messages-retry');
                openChatModal();
            }
        }

        var sidebarSearch = root.querySelector("[data-messages-sidebar-search-input]");
        function filterThreads() {
                var q = String(sidebarSearch ? sidebarSearch.value : "").toLocaleLowerCase('tr-TR').trim();
                var threadItems = root.querySelectorAll('[data-thread-item]');
                var visibleCount = 0;
                for (var i = 0; i < threadItems.length; i++) {
                    var item = threadItems[i];
                    var strongEl = item.querySelector("strong");
                    var previewEl = item.querySelector(".messages-thread-preview");
                    var username = strongEl ? (strongEl.textContent || "").toLocaleLowerCase('tr-TR') : "";
                    var preview = previewEl ? (previewEl.textContent || "").toLocaleLowerCase('tr-TR') : "";
                    item.hidden = username.indexOf(q) < 0 && preview.indexOf(q) < 0;
                    if (!item.hidden) visibleCount++;
                }
                var noResults = root.querySelector('[data-messages-no-results]');
                if (noResults) noResults.hidden = !q || visibleCount > 0;
                var emptyState = root.querySelector('.messages-empty-state');
                if (emptyState) emptyState.hidden = !!q;
                syncThreadSelection();
        }
        if (sidebarSearch) {
            sidebarSearch.addEventListener("input", filterThreads);
        }

        function confirmThreadDelete(peerName) {
            var name = String(peerName || "Bu kullanıcı").trim() || "Bu kullanıcı";
            var message = name + " ile olan sohbet mesaj listenizden kalıcı olarak silinecek. Eski mesajlar size tekrar gösterilmeyecek. Bu işlem geri alınamaz.";
            return window.appConfirm(message, {
                title: "Sohbeti sil?",
                ok: "Kalıcı olarak sil",
                cancel: "Vazgeç",
                tone: "danger"
            });
        }

        function syncThreadSelection() {
            if (!bulkActions) return;
            var rows = Array.from(root.querySelectorAll("[data-thread-item]"));
            var existing = new Set(rows.map(function (row) { return Number(row.dataset.threadId); }));
            selectedThreads.forEach(function (id) {
                if (!existing.has(id)) selectedThreads.delete(id);
            });
            if (!rows.length) selectingThreads = false;
            bulkActions.hidden = !rows.length;
            bulkControls.hidden = !selectingThreads;
            bulkToggle.setAttribute("aria-expanded", String(selectingThreads));
            bulkToggle.disabled = bulkPending;
            bulkDelete.disabled = bulkPending || selectedThreads.size === 0;
            selectedCount.textContent = selectedThreads.size + " sohbet seçildi";

            var available = 0;
            var checked = 0;
            rows.forEach(function (row) {
                var id = Number(row.dataset.threadId);
                var checkbox = row.querySelector("[data-messages-thread-select]");
                if (checkbox) {
                    checkbox.hidden = !selectingThreads;
                    checkbox.checked = selectedThreads.has(id);
                    checkbox.disabled = bulkPending || Boolean(pendingThreadDeletes[id]);
                }
                row.classList.toggle("is-selected", selectingThreads && selectedThreads.has(id));
                if (!row.hidden && !pendingThreadDeletes[id]) {
                    available++;
                    if (selectedThreads.has(id)) checked++;
                }
            });
            selectAllThreads.disabled = bulkPending || available === 0;
            selectAllThreads.checked = available > 0 && checked === available;
            selectAllThreads.indeterminate = checked > 0 && checked < available;
        }

        if (bulkActions) {
            bulkToggle.addEventListener("click", function () {
                selectingThreads = !selectingThreads;
                if (!selectingThreads) selectedThreads.clear();
                syncThreadSelection();
            });
            root.addEventListener("change", function (event) {
                if (!selectingThreads || bulkPending) return;
                if (event.target === selectAllThreads) {
                    root.querySelectorAll("[data-thread-item]:not([hidden])").forEach(function (row) {
                        var id = Number(row.dataset.threadId);
                        if (pendingThreadDeletes[id]) return;
                        if (selectAllThreads.checked) selectedThreads.add(id);
                        else selectedThreads.delete(id);
                    });
                } else if (event.target.matches("[data-messages-thread-select]")) {
                    var id = Number(event.target.closest("[data-thread-item]").dataset.threadId);
                    if (event.target.checked) selectedThreads.add(id);
                    else selectedThreads.delete(id);
                } else {
                    return;
                }
                syncThreadSelection();
            });
            bulkDelete.addEventListener("click", function () {
                var ids = Array.from(selectedThreads).filter(function (id) { return !pendingThreadDeletes[id]; });
                if (bulkPending || ids.length === 0) return;
                var requestedIds = [];
                var deleted = false;
                bulkPending = true;
                syncThreadSelection();
                window.appConfirm(ids.length + " sohbet mesaj listenizden kaldırılacak. Eski mesajlar size tekrar gösterilmeyecek.", {
                    title: "Seçilen sohbetler silinsin mi?",
                    ok: "Sohbetleri sil",
                    cancel: "Vazgeç",
                    tone: "danger"
                }).then(function (confirmed) {
                    if (!confirmed) return;
                    requestedIds = ids.filter(function (id) { return selectedThreads.has(id) && !pendingThreadDeletes[id]; });
                    if (requestedIds.length === 0) return;
                    requestedIds.forEach(function (id) { pendingThreadDeletes[id] = true; });
                    var payload = new FormData();
                    payload.append("action", "delete_threads");
                    payload.append("_token", csrfToken);
                    requestedIds.forEach(function (id) { payload.append("thread_ids[]", String(id)); });
                    return fetchJson(apiUrl, { method: "POST", body: payload, notifyError: false }).then(function (data) {
                        if (!data || !data.ok || !Array.isArray(data.thread_ids)) {
                            throw new Error(data && data.message ? data.message : "Sohbetler silinemedi.");
                        }
                        selectingThreads = false;
                        selectedThreads.clear();
                        removeThreadsFromPage(data.thread_ids, data.unread_count);
                        deleted = true;
                    });
                }).catch(function (error) {
                    toast(error && error.message ? error.message : "Sohbetler silinemedi.", "error");
                }).finally(function () {
                    requestedIds.forEach(function (id) { delete pendingThreadDeletes[id]; });
                    bulkPending = false;
                    syncThreadSelection();
                    if (deleted && !bulkActions.hidden) bulkToggle.focus();
                });
            });
            syncThreadSelection();
        }

        function refreshTopbarMessages() {
            if (window.publicTopbar && typeof window.publicTopbar.refreshMessages === "function") {
                window.publicTopbar.refreshMessages();
            }
        }

        function setTopbarMessageBadge(unreadCount, force) {
            if (!window.publicTopbar) return;
            var updater = window.publicTopbar.setMessageBadgeCount || window.publicTopbar.updateMessageBadge;
            if (typeof updater === "function") {
                updater(unreadCount, force ? { force: true } : undefined);
            }
        }

        function refreshPageUnreadCount() {
            if (apiUrl === "") return;
            var url = new URL(apiUrl, window.location.origin);
            url.searchParams.set("action", "list");
            url.searchParams.set("limit", "1");
            var version = inboxVersion;
            fetchJson(url.toString(), {
                headers: { "X-Requested-With": "XMLHttpRequest" },
                cache: 'no-store',
                notifyError: false
            }).then(function (data) {
                if (data && data.ok && version === inboxVersion) {
                    updateThreadSummary(data.unread_count);
                    setTopbarMessageBadge(data.unread_count, true);
                }
            }).catch(function () {});
        }

        function updateThreadSummary(unreadCount) {
            var threadCountNode = root.querySelector("[data-messages-thread-count]");
            var unreadCountNode = root.querySelector("[data-messages-unread-count]");
            var rows = root.querySelectorAll("[data-thread-item]");
            if (threadCountNode) {
                threadCountNode.textContent = Number(rows.length || 0).toLocaleString("tr-TR");
            }
            if (unreadCountNode && Number.isFinite(Number(unreadCount))) {
                unreadCountNode.textContent = Math.max(0, Number(unreadCount || 0)).toLocaleString("tr-TR");
            }

            var list = root.querySelector("[data-messages-thread-list]");
            if (list && rows.length === 0) {
                var empty = document.createElement("div");
                empty.className = "messages-empty-state";
                empty.innerHTML = '<i class="bi bi-inbox" aria-hidden="true"></i><p>Henüz sohbet yok. Yeni mesaj butonu ile yeni bir sohbet başlatabilirsiniz.</p>';
                list.replaceWith(empty);
            }
        }

        function removeThreadFromPage(threadId, unreadCount) {
            removeThreadsFromPage([threadId], unreadCount);
        }

        function removeThreadsFromPage(threadIds, unreadCount) {
            var ids = threadIds.map(Number).filter(function (id) { return Number.isSafeInteger(id) && id > 0; });
            if (ids.length === 0) return;
            inboxVersion++;
            ids.forEach(function (id) {
                var row = root.querySelector('[data-thread-item][data-thread-id="' + id + '"]');
                if (row) row.remove();
                selectedThreads.delete(id);
            });
            updateThreadSummary(unreadCount);
            filterThreads();
            if (Number.isFinite(Number(unreadCount))) setTopbarMessageBadge(unreadCount, true);
            refreshTopbarMessages();
            window.publicTopbar?.refreshNotifications?.();
            if (!Number.isFinite(Number(unreadCount))) refreshPageUnreadCount();

            if (ids.includes(activeThreadId)) {
                activeThreadId = 0;
                root.setAttribute("data-active-thread-id", "0");
                window.location.assign(messagesUrl);
            }
        }

        function updateInboxThreads(threads, unreadCount) {
            var sidebar = root.querySelector('.messages-sidebar');
            if (!sidebar) return;
            var list = sidebar.querySelector('[data-messages-thread-list]');
            var visibleIds = new Set(threads.map(function(thread) { return Number(thread.thread_id || 0); }));
            if (list) list.querySelectorAll('[data-thread-item]').forEach(function(row) {
                var id = Number(row.getAttribute('data-thread-id') || 0);
                if (!visibleIds.has(id) && !pendingThreadDeletes[id]) row.remove();
            });
            if (!list && threads.length) {
                sidebar.querySelector('.messages-empty-state')?.remove();
                list = document.createElement('div');
                list.className = 'messages-thread-list';
                list.setAttribute('data-messages-thread-list', '');
                sidebar.appendChild(list);
            }
            threads.forEach(function(thread, index) {
                var id = Number(thread.thread_id || 0);
                if (!list || id <= 0 || pendingThreadDeletes[id]) return;
                var row = list.querySelector('[data-thread-id="' + id + '"]');
                if (!row) {
                    row = document.createElement('div');
                    row.className = 'messages-thread-row';
                    row.setAttribute('data-thread-item', '');
                    row.setAttribute('data-thread-id', String(id));
                    row.setAttribute('data-with-user-id', String(Number(thread.with_user_id || 0)));
                    row.innerHTML = '<a class="messages-thread-item" href="' + escapeHtml(thread.thread_url) + '">'
                        + '<span class="messages-avatar-presence messages-avatar-presence--thread"><img width="42" height="42" loading="lazy" data-ui-avatar-img src="' + escapeHtml(thread.with_user_avatar) + '" alt="' + escapeHtml(thread.with_user_name) + '">'
                        + '<span class="messages-presence-dot" data-messages-thread-presence data-presence-user-id="' + Number(thread.with_user_id || 0) + '"></span></span>'
                        + '<span class="messages-thread-main"><span class="messages-thread-topline"><strong>' + escapeHtml(thread.with_user_name) + '</strong><time></time></span><span class="messages-thread-preview"></span></span></a>'
                        + '<input type="checkbox" class="messages-thread-checkbox" data-messages-thread-select hidden aria-label="' + escapeHtml(thread.with_user_name || "Kullanıcı") + ' ile sohbeti seç">'
                        + '<button type="button" class="messages-thread-delete" data-messages-thread-delete data-delete-thread-id="' + id + '" data-delete-thread-name="' + escapeHtml(thread.with_user_name) + '" aria-label="' + escapeHtml(thread.with_user_name) + ' ile sohbeti sil" title="Sohbeti sil"><i class="bi bi-trash3" aria-hidden="true"></i></button>';
                    list.prepend(row);
                }
                row.classList.toggle('is-active', id === activeThreadId);
                row.querySelector('a').classList.toggle('is-active', id === activeThreadId);
                if (id === activeThreadId) row.querySelector('a').setAttribute('aria-current', 'true');
                else row.querySelector('a').removeAttribute('aria-current');
                if (list.children[index] !== row) list.insertBefore(row, list.children[index] || null);
                var preview = row.querySelector('.messages-thread-preview');
                var time = row.querySelector('time');
                if (preview) preview.textContent = thread.last_message_preview || '';
                if (time) {
                    time.textContent = thread.last_message_at_label || '';
                    time.setAttribute('datetime', thread.last_message_at || '');
                }
                updatePresenceIndicator(row.querySelector('[data-messages-thread-presence]'), thread);
                var readState = row.querySelector('.messages-thread-read-state');
                if (thread.last_message_is_mine) {
                    if (!readState) {
                        readState = document.createElement('span');
                        readState.className = 'messages-thread-read-state';
                        row.querySelector('.messages-thread-main').appendChild(readState);
                    }
                    readState.classList.toggle('is-read', !!thread.last_message_read);
                    readState.textContent = thread.last_message_read ? 'Okundu' : 'Gönderildi';
                } else if (readState) readState.remove();
                var count = id === activeThreadId && isConversationVisible() ? 0 : Number(thread.unread_count || 0);
                var badge = row.querySelector('.messages-thread-unread');
                if (count > 0 && !badge) {
                    badge = document.createElement('span');
                    badge.className = 'messages-thread-unread';
                    row.querySelector('a').appendChild(badge);
                }
                if (badge) {
                    badge.hidden = count <= 0;
                    badge.textContent = count > 99 ? '99+' : String(count);
                }
            });
            updateThreadSummary(unreadCount);
            setTopbarMessageBadge(unreadCount, true);
            filterThreads();
        }

        var inboxPolling = false;
        var inboxPending = false;
        function pollInbox() {
            if (document.hidden || !apiUrl) return Promise.resolve();
            if (inboxPolling) { inboxPending = true; return Promise.resolve(); }
            inboxPolling = true;
            var version = inboxVersion;
            var url = new URL(apiUrl, window.location.origin);
            url.searchParams.set('action', 'list');
            url.searchParams.set('limit', '80');
            url.searchParams.set('active_thread_id', String(isConversationVisible() ? activeThreadId : 0));
            var controller = new AbortController();
            var timeout = window.setTimeout(function() { controller.abort(); }, 10000);
            return fetchJson(url.toString(), { cache: 'no-store', notifyError: false, signal: controller.signal })
                .then(function(data) {
                    if (version !== inboxVersion) { inboxPending = true; return; }
                    if (data.ok && Array.isArray(data.threads)) updateInboxThreads(data.threads, data.unread_count);
                })
                .catch(function() {})
                .finally(function() {
                    window.clearTimeout(timeout);
                    inboxPolling = false;
                    if (inboxPending) { inboxPending = false; pollInbox(); }
                });
        }

        root.addEventListener("click", function (event) {
            var button = event.target.closest("[data-messages-thread-delete]");
            if (!button || !root.contains(button) || button.disabled) return;
            event.preventDefault();
            event.stopPropagation();

            var threadId = Number(button.getAttribute("data-delete-thread-id") || 0);
            if (threadId <= 0 || pendingThreadDeletes[threadId]) return;

            confirmThreadDelete(button.getAttribute("data-delete-thread-name")).then(function (confirmed) {
                if (!confirmed || pendingThreadDeletes[threadId]) return;

                pendingThreadDeletes[threadId] = true;
                button.disabled = true;
                button.setAttribute("aria-busy", "true");
                var icon = button.querySelector("i");
                var originalIconClass = icon ? icon.className : "";
                if (icon) icon.className = "bi bi-arrow-repeat";

                var payload = new FormData();
                payload.append("action", "delete_thread");
                payload.append("_token", csrfToken);
                payload.append("thread_id", String(threadId));

                fetchJson(apiUrl, {
                    method: "POST",
                    body: payload,
                    headers: { "X-Requested-With": "XMLHttpRequest" },
                    notifyError: false
                })
                .then(function (data) {
                    if (!data || !data.ok) {
                        throw new Error(data && data.message ? data.message : "Sohbet silinemedi.");
                    }
                    toast(data.message || "Sohbet silindi.", "success");
                    removeThreadFromPage(threadId, data.unread_count);
                })
                .catch(function (error) {
                    toast(error && error.message ? error.message : "Sohbet silinemedi.", "error");
                })
                .finally(function () {
                    delete pendingThreadDeletes[threadId];
                    if (button.isConnected) {
                        button.disabled = false;
                        button.removeAttribute("aria-busy");
                        if (icon) icon.className = originalIconClass;
                    }
                });
            });
        });

        // ==========================================
        // Typing Status Helper Functions
        // ==========================================
        var lastTypingSent = 0;
        var stopTypingTimer = null;
        var isTypingActive = false;

        function sendStopTyping() {
            if (!isTypingActive && lastTypingSent === 0) return;
            if (stopTypingTimer) {
                clearTimeout(stopTypingTimer);
                stopTypingTimer = null;
            }
            isTypingActive = false;
            lastTypingSent = 0;
            if (activeThreadId > 0) {
                var fdStop = new FormData();
                fdStop.append("action", "stop_typing");
                fdStop.append("_token", csrfToken);
                fdStop.append("thread_id", activeThreadId);
                postSilently(apiUrl, fdStop);
            }
        }

        function sendStartTyping() {
            var now = Date.now();
            if (!isTypingActive || (now - lastTypingSent > 2000)) {
                lastTypingSent = now;
                isTypingActive = true;
                if (activeThreadId > 0) {
                    var fd = new FormData();
                    fd.append("action", "typing");
                    fd.append("_token", csrfToken);
                    fd.append("thread_id", activeThreadId);
                    postSilently(apiUrl, fd);
                }
            }
            if (stopTypingTimer) {
                clearTimeout(stopTypingTimer);
            }
            stopTypingTimer = setTimeout(sendStopTyping, 3500);
        }

        // ==========================================
        // Composer & AJAX Send
        // ==========================================
        var sendButton = sendForm ? sendForm.querySelector('button[type="submit"]') : null;
        function syncComposerState() {
            if (sendButton) sendButton.disabled = sendingMessage || !composerTextarea || !composerTextarea.value.trim();
        }
        syncComposerState();
        if (composerTextarea) {
            composerTextarea.addEventListener("input", function () {
                syncComposerState();
                this.style.height = "auto";
                var newHeight = this.scrollHeight;
                if (newHeight > 120) {
                    this.style.height = "120px";
                    this.style.overflowY = "auto";
                } else {
                    this.style.height = newHeight + "px";
                    this.style.overflowY = "hidden";
                }
            });

            composerTextarea.addEventListener("keydown", function (e) {
                if (e.key === "Enter" && !e.shiftKey && !e.isComposing && e.keyCode !== 229) {
                    e.preventDefault();
                    var form = this.closest("form");
                    if (form) {
                        var submitBtn = form.querySelector("button[type='submit']");
                        if (submitBtn) submitBtn.click();
                        else form.submit();
                    }
                }
            });

            composerTextarea.addEventListener("input", function() {
                if (this.value.trim().length > 0) {
                    sendStartTyping();
                } else {
                    sendStopTyping();
                }
            });
        }

        // ==========================================
        // Message Rendering & Actions
        // ==========================================
        function handleMessageAction(e) {
            var btn = e.target.closest('button[data-msg-action]');
            if (!btn) return;

            var article = btn.closest('article.msg');
            var msgId = article ? Number(article.getAttribute('data-message-id')) : 0;
            if (msgId <= 0) return;

            var action = btn.getAttribute('data-msg-action');
            if (action === 'delete') {
                var confirmDelete = window.TMUI.confirm("Bu mesajı silmek istediğinize emin misiniz?", {
                    title: "Mesaj silinsin mi?",
                    ok: "Sil",
                    cancel: "Vazgeç",
                    tone: "danger"
                });
                confirmDelete.then(function (confirmed) {
                    if (!confirmed) return;
                    var fd = new FormData();
                    fd.append("action", "delete");
                    fd.append("_token", csrfToken);
                    fd.append("message_id", msgId);
                    fetchJson(apiUrl, { method: "POST", body: fd, headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function(data) {
                        if (data.ok) {
                            applyMessageChange(data.updated_message || {id: msgId, body: 'Bu mesaj silindi', is_deleted: true});
                            toast(data.message || "Mesaj silindi.", "success");
                            pollThread(false); // refresh thread
                        }
                        else toast(data.message || "Hata oluştu", "error");
                    })
                    .catch(function (error) {
                        toast(error && error.message ? error.message : "Mesaj silinemedi.", "error");
                    });
                });
            } else if (action === 'edit') {
                var msgBodyEl = article.querySelector('.msg-body');
                var oldText = msgBodyEl.textContent.trim();
                var promptPromise = typeof window.appPrompt === "function"
                    ? window.appPrompt("Mesajı düzenle", {
                        title: "Mesajı düzenle",
                        value: oldText,
                        input: "textarea",
                        rows: 8,
                        ok: "Kaydet",
                        cancel: "Vazgeç",
                        icon: "bi-pencil"
                    })
                    : Promise.resolve(null);
                promptPromise.then(function (newBody) {
                    if (newBody === null || !String(newBody || "").trim()) {
                        return;
                    }
                    var fd2 = new FormData();
                    fd2.append("action", "edit");
                    fd2.append("_token", csrfToken);
                    fd2.append("message_id", msgId);
                    fd2.append("body", newBody);
                    fetchJson(apiUrl, { method: "POST", body: fd2, headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function(data) {
                        if (data.ok) {
                            applyMessageChange(data.updated_message || {id: msgId, body: newBody, is_deleted: false});
                            toast(data.message || "Mesaj duzenlendi.", "success");
                            pollThread(false); // refresh thread
                        }
                        else toast(data.message || "Hata oluştu", "error");
                    })
                    .catch(function (error) {
                        toast(error && error.message ? error.message : "Mesaj duzenlenemedi.", "error");
                    });
                });
            }
        }

        if (stream) {
            stream.addEventListener('click', handleMessageAction);
        }

        function mergeMessages(newMessages) {
            var map = {};
            threadMessages.forEach(function(m) { map[m.id] = m; });
            newMessages.forEach(function(m) { map[m.id] = m; });
            threadMessages = Object.values(map).sort(function(a, b) { return a.id - b.id; });
        }

        function applyMessageChange(patch) {
            var id = Number(patch && patch.id || 0);
            if (id <= 0) return;
            threadVersion++;
            inboxVersion++;
            threadMessages = threadMessages.map(function(message) {
                return Number(message.id) === id ? Object.assign({}, message, patch, {id: id}) : message;
            });
            renderStream();
            pollInbox();
        }

        function formatDateOnlyLabel(ymd) {
            var parts = String(ymd || "").split("-");
            if (parts.length !== 3) {
                return "";
            }

            return parts[2] + "." + parts[1] + "." + parts[0];
        }

        function renderStream() {
            if (!stream || !activeThreadData) return;
            if (threadMessages.length === 0) {
                var emptyMarkup = '<div class="messages-stream-empty"><i class="bi bi-envelope-open" aria-hidden="true"></i><p>Henüz mesaj yok. Bir merhaba ile başlayabilirsin.</p></div>';
                if (lastRenderedStreamMarkup !== emptyMarkup) stream.innerHTML = emptyMarkup;
                lastRenderedStreamMarkup = emptyMarkup;
                updateTypingIndicator();
                return;
            }

            var html = "";
            var prevDate = null;
            var prevSenderId = null;
            var today = new Date();

            threadMessages.forEach(function(msg, i) {
                var isMine = msg.is_mine;
                var senderId = msg.sender_user_id;
                var nextSenderId = (i + 1 < threadMessages.length) ? threadMessages[i+1].sender_user_id : null;

                var msgDateRaw = msg.created_at || "";
                var msgDate = msgDateRaw.split(/[T ]/)[0];
                var nextDate = i + 1 < threadMessages.length ? String(threadMessages[i + 1].created_at || '').split(/[T ]/)[0] : null;
                var isGroupStart = prevSenderId === null || prevSenderId !== senderId || prevDate !== msgDate;
                var isGroupEnd = nextSenderId === null || nextSenderId !== senderId || nextDate !== msgDate;

                if (msgDate !== prevDate && msgDate !== "1970-01-01") {
                    var label = formatDateOnlyLabel(msgDate);
                    html += '<div class="msg-date-separator"><span>' + escapeHtml(label) + '</span></div>';
                }
                prevDate = msgDate;

                var groupClasses = "msg " + (isMine ? "is-mine" : "is-theirs");
                if (isGroupStart) groupClasses += " msg-group-first";
                if (isGroupEnd) groupClasses += " msg-group-last";
                if (!isGroupStart && !isGroupEnd) groupClasses += " msg-group-middle";
                if (msg.is_deleted) groupClasses += " is-deleted";

                var showAvatar = !isMine && (isGroupEnd || (!isGroupStart && !isGroupEnd && i === threadMessages.length - 1));

                html += '<article class="' + groupClasses + '" data-message-id="' + msg.id + '">';

                if (!isMine) {
                    html += '<div class="msg-avatar">';
                    if (showAvatar) {
                        html += '<img src="' + escapeHtml(activeThreadData.with_user_avatar) + '" alt="' + escapeHtml(activeThreadData.with_user_name) + '" width="32" height="32" loading="lazy" data-ui-avatar-img>';
                    }
                    html += '</div>';
                }

                html += '<div class="msg-content">';

                // Content body
                html += '<div class="msg-body">';
                if (msg.is_deleted) {
                    html += '<em>' + escapeHtml(msg.body) + '</em>';
                } else {
                    html += escapeHtml(msg.body);
                }
                html += '</div>';

                // Meta info
                if (isGroupEnd || isMine) {
                    html += '<div class="msg-meta">';
                    html += '<time datetime="' + escapeHtml(msg.created_at) + '">' + escapeHtml(msg.created_at_label) + '</time>';
                    if (isMine) {
                        var titleAttr = (msg.is_read_by_recipient && msg.read_at_label) ? ' title="Görüldü: ' + escapeHtml(msg.read_at_label) + '"' : '';
                        html += '<span class="msg-read-state' + (msg.is_read_by_recipient ? ' is-read' : '') + '" role="img" aria-label="' + (msg.is_read_by_recipient ? 'Okundu' : 'Gönderildi') + '"' + titleAttr + '>';
                        if (msg.is_read_by_recipient) {
                            html += '<i class="bi bi-check-all" aria-hidden="true"></i>';
                        } else {
                            html += '<i class="bi bi-check" aria-hidden="true"></i>';
                        }
                        html += '</span>';
                    }
                    html += '</div>';
                }
                html += '</div>'; // close msg-content

                // Options menu (if mine and not deleted)
                if (isMine && !msg.is_deleted) {
                    var msgTime = new Date(msg.created_at.replace(' ', 'T')).getTime();
                    var isOld = (today.getTime() - msgTime) > 15 * 60 * 1000;
                    if (!isOld || isNaN(msgTime)) {
                        html += '<div class="msg-options dropdown">';
                        html += '<button class="msg-options-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mesaj seçenekleri"><i class="bi bi-three-dots" aria-hidden="true"></i></button>';
                        html += '<ul class="dropdown-menu dropdown-menu-end">';
                        html += '<li><button class="dropdown-item" type="button" data-msg-action="edit"><i class="bi bi-pencil"></i> Düzenle</button></li>';
                        html += '<li><button class="dropdown-item text-danger" type="button" data-msg-action="delete"><i class="bi bi-trash"></i> Sil</button></li>';
                        html += '</ul></div>';
                    }
                }

                html += '</article>';
                prevSenderId = senderId;
            });

            // Keep selections, focused actions and Bootstrap dropdown state during unchanged polls.
            if (lastRenderedStreamMarkup !== html) {
                stream.innerHTML = html;
                lastRenderedStreamMarkup = html;
            }
            updateTypingIndicator();
        }

        function updateTypingIndicator() {
            if (!stream || !activeThreadData) return;
            var indicator = stream.querySelector('.msg-typing-wrapper');
            var isTyping = Boolean(activeThreadData.is_typing_now);
            if (isTyping === Boolean(indicator)) return;

            var wasAtBottom = stream.scrollHeight - stream.scrollTop - stream.clientHeight < 50;
            if (isTyping) {
                var html = '<article class="msg is-theirs msg-group-last msg-typing-wrapper" role="status">';
                html += '<div class="msg-avatar">';
                if (activeThreadData.with_user_avatar) {
                    html += '<img src="' + escapeHtml(activeThreadData.with_user_avatar) + '" alt="' + escapeHtml(activeThreadData.with_user_name) + '" width="32" height="32" loading="lazy" data-ui-avatar-img>';
                }
                html += '</div>';
                html += '<div class="msg-content">';
                html += '<div class="msg-typing-indicator">';
                html += '<span><strong>' + escapeHtml(activeThreadData.with_user_name) + '</strong> yazıyor</span>';
                html += '<div class="typing-dots" aria-hidden="true"><div class="dot"></div><div class="dot"></div><div class="dot"></div></div>';
                html += '</div>';
                html += '</div>';
                html += '</article>';
                stream.insertAdjacentHTML('beforeend', html);
            } else {
                indicator.remove();
            }
            if (wasAtBottom) stream.scrollTop = stream.scrollHeight;
        }

        // ==========================================
        // Infinite Scroll History
        // ==========================================
        if (stream) {
            stream.addEventListener('scroll', function() {
                if (stream.scrollTop === 0 && !historyLoading && !historyExhausted && threadMessages.length > 0) {
                    historyLoading = true;
                    var beforeId = threadMessages[0].id;

                    var url = new URL(apiUrl, window.location.origin);
                    url.searchParams.set("action", "history");
                    url.searchParams.set("thread_id", activeThreadId);
                    url.searchParams.set("before_id", beforeId);

                    var controller = new AbortController();
                    var timeout = window.setTimeout(function() { controller.abort(); }, 10000);
                    fetchJson(url.toString(), { headers: { "X-Requested-With": "XMLHttpRequest" }, cache: 'no-store', notifyError: false, signal: controller.signal })
                    .then(function(data) {
                        if (data.ok && data.messages) {
                            if (data.messages.length === 0) {
                                historyExhausted = true;
                            } else {
                                // Preserve where the reader is when the response arrives.
                                var previousHeight = stream.scrollHeight;
                                var previousTop = stream.scrollTop;
                                mergeMessages(data.messages);
                                renderStream();
                                stream.scrollTop = previousTop + stream.scrollHeight - previousHeight;
                            }
                        }
                    })
                    .catch(function(error) {
                        toast(error && error.name !== 'AbortError' && error.message ? error.message : 'Geçmiş mesajlar yüklenemedi. Tekrar denemek için yukarı kaydırın.', 'error');
                    })
                    .finally(function() {
                        window.clearTimeout(timeout);
                        historyLoading = false;
                    });
                }
            });
        }

        if (sendForm) {
            sendForm.addEventListener("submit", function(e) {
                e.preventDefault();
                if (sendingMessage) return;
                var composerValue = composerTextarea ? composerTextarea.value : '';
                var body = composerTextarea ? composerTextarea.value.trim() : "";
                if (!body) return;
                sendingMessage = true;

                var btn = sendForm.querySelector("button[type='submit']");
                var origBtnHtml = null;
                if (btn) {
                    origBtnHtml = btn.innerHTML;
                    btn.disabled = true;
                    btn.classList.add('is-submitting');
                    btn.setAttribute('aria-busy', 'true');
                }

                var fd = new FormData(sendForm);
                fetchJson(apiUrl, {
                    method: "POST",
                    body: fd,
                    headers: { "X-Requested-With": "XMLHttpRequest" }
                })
                .then(function(data) {
                    if (data.ok) {
                        threadVersion++;
                        inboxVersion++;
                        if (composerTextarea && composerTextarea.value === composerValue) {
                            composerTextarea.value = "";
                            composerTextarea.style.height = "auto";
                            composerTextarea.focus();
                        }
                        toast(data.message || "Mesaj gonderildi.", "success");

                        // Sohbet ve thread_id güncellenmesi
                        if (data.thread_id && Number(data.thread_id) > 0) {
                            activeThreadId = Number(data.thread_id);
                            root.setAttribute("data-active-thread-id", String(activeThreadId));
                            var threadInput = sendForm.querySelector('input[name="thread_id"]');
                            if (threadInput) threadInput.value = String(activeThreadId);
                        }

                        sendStopTyping();

                        // Anında görünmesi için anlık mesaj nesnesi ekle (Optimistic Rendering)
                        var sentMsgId = Number(data.message_id || Date.now());
                        var nowObj = new Date();
                        var pad = function(n) { return n < 10 ? '0' + n : String(n); };
                        var nowStr = nowObj.getFullYear() + '-' + pad(nowObj.getMonth() + 1) + '-' + pad(nowObj.getDate()) + ' ' + pad(nowObj.getHours()) + ':' + pad(nowObj.getMinutes()) + ':' + pad(nowObj.getSeconds());
                        var timeLabel = pad(nowObj.getHours()) + ':' + pad(nowObj.getMinutes());

                        if (!activeThreadData) {
                            activeThreadData = {
                                with_user_name: 'Kullanıcı',
                                with_user_avatar: '',
                                is_typing_now: false
                            };
                        }

                        var optMsg = {
                            id: sentMsgId,
                            thread_id: activeThreadId,
                            sender_user_id: currentUserId,
                            body: body,
                            is_mine: true,
                            is_deleted: false,
                            created_at: nowStr,
                            created_at_label: timeLabel,
                            is_read_by_recipient: false,
                            read_at_label: ""
                        };
                        mergeMessages([optMsg]);
                        renderStream();
                        if (stream) stream.scrollTop = stream.scrollHeight;

                        // Sunucudan mesajları kesin güncelle
                        pollThread(true);
                        pollInbox();
                    } else {
                        toast(data.message || "Mesaj gonderilemedi", "error");
                    }
                })
                .catch(function(error) {
                    toast(error && error.message ? error.message : "Baglanti hatasi", "error");
                })
                .finally(function() {
                    sendingMessage = false;
                    if (btn) {
                        btn.disabled = false;
                        btn.classList.remove('is-submitting');
                        btn.setAttribute('aria-busy', 'false');
                        if (origBtnHtml !== null) {
                            btn.innerHTML = origBtnHtml;
                        }
                        if (btn.dataset.originalHtml) {
                            btn.innerHTML = btn.dataset.originalHtml;
                            delete btn.dataset.originalHtml;
                        }
                    }
                    syncComposerState();
                });
            });
        }

        function updateThreadPresence(thread) {
            if (!thread) return;

            var threadId = Number(thread.thread_id || 0);
            if (threadId <= 0) return;

            var threadItem = root.querySelector('[data-thread-id="' + threadId + '"]');
            if (threadItem) {
                updatePresenceIndicator(
                    threadItem.querySelector("[data-messages-thread-presence]"),
                    thread
                );
            }

            if (threadId === activeThreadId) {
                updatePresenceIndicator(
                    root.querySelector("[data-messages-active-presence]"),
                    thread
                );
            }
        }

        var isPolling = false;
        var pollPending = false;
        var pollPendingForceScroll = false;

        function pollThread(forceScroll) {
            if (!isConversationVisible()) return Promise.resolve();
            if (isPolling) {
                pollPending = true;
                if (forceScroll) pollPendingForceScroll = true;
                return Promise.resolve();
            }
            isPolling = true;
            var version = threadVersion;
            var requestedThreadId = activeThreadId;

            var url = new URL(apiUrl, window.location.origin);
            url.searchParams.set("action", "thread");
            url.searchParams.set("thread_id", activeThreadId);

            var controller = new AbortController();
            var timeout = window.setTimeout(function () { controller.abort(); }, 10000);
            return fetchJson(url.toString(), {
                headers: { "X-Requested-With": "XMLHttpRequest" },
                cache: 'no-store',
                signal: controller.signal,
                notifyError: false
            })
            .then(function(data) {
                if (version !== threadVersion || requestedThreadId !== activeThreadId) {
                    pollPending = true;
                    return;
                }
                if (data.ok && data.thread && data.messages) {
                    var wasAtBottom = false;
                    if (stream) {
                        wasAtBottom = stream.scrollHeight - stream.scrollTop - stream.clientHeight < 50;
                    }

                    activeThreadData = data.thread;
                    updateThreadPresence(data.thread);
                    mergeMessages(data.messages);
                    renderStream();

                    if (stream && (wasAtBottom || forceScroll)) {
                        stream.scrollTop = stream.scrollHeight;
                    }

                    if (typeof data.unread_count !== "undefined") {
                        setTopbarMessageBadge(data.unread_count, true);
                    }

                    // Optional: update sidebar thread preview
                    var thItem = root.querySelector('[data-thread-id="' + activeThreadId + '"]');
                    if (thItem && data.thread) {
                        var previewEl = thItem.querySelector('.messages-thread-preview');
                        var timeEl = thItem.querySelector('.messages-thread-topline time');
                        if (previewEl) previewEl.textContent = data.thread.last_message_preview;
                        if (timeEl) timeEl.textContent = data.thread.last_message_at_label;
                    }
                }
            })
            .catch(function(error) {
                if (Number(error && error.status) === 404 && requestedThreadId === activeThreadId) {
                    activeThreadId = 0;
                    root.setAttribute('data-active-thread-id', '0');
                    window.location.assign(messagesUrl);
                }
            })
            .finally(function() {
                window.clearTimeout(timeout);
                isPolling = false;
                if (pollPending) {
                    var nextForce = pollPendingForceScroll;
                    pollPending = false;
                    pollPendingForceScroll = false;
                    pollThread(nextForce);
                }
            });
        }

        // Initial fetch to populate threadMessages array properly
        if (activeThreadId > 0) {
            pollThread(true);
        }

        function handleRealtimeEvent(data) {
            if (!data || typeof data.type !== "string") {
                return;
            }

            if ((data.type === "thread_cleared" || data.type === "threads_cleared") && Number(data.user_id || 0) === currentUserId) {
                var clearedIds = Array.isArray(data.thread_ids) ? data.thread_ids : [data.thread_id];
                removeThreadsFromPage(clearedIds.filter(function (id) { return !pendingThreadDeletes[Number(id)]; }));
                return;
            }

            if (data.type === 'new_message' && !isConversationVisible()) {
                pollInbox();
                return;
            }

            if (Number(data.thread_id || 0) === activeThreadId) {
                if (data.type === "typing") {
                    if (Number(data.user_id || 0) !== currentUserId && activeThreadData) {
                        activeThreadData.is_typing_now = true;
                        updateTypingIndicator();
                        clearTimeout(peerTypingTimer);
                        peerTypingTimer = setTimeout(function () {
                            if (activeThreadData) {
                                activeThreadData.is_typing_now = false;
                                updateTypingIndicator();
                            }
                        }, 4000);
                    }
                } else if (data.type === "stop_typing") {
                    if (Number(data.user_id || 0) !== currentUserId && activeThreadData) {
                        activeThreadData.is_typing_now = false;
                        clearTimeout(peerTypingTimer);
                        updateTypingIndicator();
                    }
                } else if (data.type === 'edit_message' || data.type === 'delete_message') {
                    if (data.type === 'delete_message') applyMessageChange({id: data.message_id, body: 'Bu mesaj silindi', is_deleted: true});
                    else if (typeof data.body === 'string') applyMessageChange({id: data.message_id, body: data.body, is_deleted: false});
                    pollThread(false);
                } else if (data.type === "new_message") {
                    pollThread(false);
                }
            } else if (data.type === "new_message") {
                pollInbox();
                var threadItem = root.querySelector('[data-thread-id="' + data.thread_id + '"]');
                if (threadItem) {
                    var preview = threadItem.querySelector(".messages-thread-preview");
                    if (preview) {
                        preview.innerHTML = "<strong>Yeni mesaj var</strong>";
                    }
                } else {
                    refreshTopbarMessages();
                    refreshPageUnreadCount();
                }
            }
        }

        var subscribedRealtimeApi = null;
        var unsubscribeRealtime = null;
        function bindMessagesRealtime() {
            var api = window.publicTopbarRealtime;
            if (api && api !== subscribedRealtimeApi && typeof api.subscribe === 'function') {
                if (typeof unsubscribeRealtime === 'function') unsubscribeRealtime();
                subscribedRealtimeApi = api;
                unsubscribeRealtime = api.subscribe(handleRealtimeEvent);
            }
        }
        bindMessagesRealtime();

        // HTTP fallback also keeps conversations current when WebSocket is unavailable.
        var activeThreadPollInterval = setInterval(function () {
            bindMessagesRealtime();
            if (activeThreadId > 0 && !document.hidden) {
                pollThread(false);
            }
        }, 2500);
        var inboxPollInterval = setInterval(pollInbox, 10000);
        pollInbox();

        function resumeMessages() {
            bindMessagesRealtime();
            if (!document.hidden) {
                pollThread(false);
                pollInbox();
            }
        }
        document.addEventListener('visibilitychange', resumeMessages);
        window.addEventListener('focus', resumeMessages);
        window.addEventListener('online', resumeMessages);
        window.addEventListener('pageshow', resumeMessages);

    }

    function startMessagesPage() {
        initMessagesPage(document.querySelector("[data-messages-root]"));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startMessagesPage);
    else startMessagesPage();
})();
