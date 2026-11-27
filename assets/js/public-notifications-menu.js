(function () {
    "use strict";

    function getPublicApi() {
        return window.publicApi && typeof window.publicApi === "object" ? window.publicApi : null;
    }

    function getCsrfToken() {
        var api = getPublicApi();
        return api && typeof api.csrfToken === "function" ? api.csrfToken() : "";
    }

    function getPublicFetchJson() {
        var api = getPublicApi();

        if (typeof window.publicFetchJson !== "function" && api && typeof api.fetchJson === "function") {
            window.publicFetchJson = api.fetchJson.bind(api);
        }

        if (typeof window.publicFetchJson === "function") {
            return window.publicFetchJson;
        }

        return api && typeof api.fetchJson === "function"
            ? api.fetchJson.bind(api)
            : null;
    }

    function setCsrfToken(token) {
        var api = getPublicApi();
        if (api && typeof api.updateCsrfToken === "function") {
            api.updateCsrfToken(token);
        }
    }

    function notifyError(error, defaultMessage) {
        var message = error && error.message ? error.message : defaultMessage;
        window.showToast(message || "Bildirim islemi tamamlanamadi.", "error");
    }

    function fetchJson(url, options) {
        var apiFetch = getPublicFetchJson();

        if (typeof apiFetch !== "function") {
            return Promise.reject(new Error("Public API helper yuklenemedi."));
        }

        return apiFetch(url, options).then(function (data) {
            if (data && (data._token || data.csrf_token)) {
                setCsrfToken(data._token || data.csrf_token);
            }
            return data;
        });
    }

    function createState(iconClass, text) {
        var state = document.createElement("div");
        state.className = "notif-menu-state";

        var icon = document.createElement("i");
        icon.className = iconClass;
        state.appendChild(icon);
        state.appendChild(document.createTextNode(text));

        return state;
    }

    function getIconState(type) {
        if (type === "success") return { icon: "bi-check-circle", state: " is-success" };
        if (type === "warning") return { icon: "bi-exclamation-triangle", state: " is-warning" };
        if (type === "error") return { icon: "bi-x-circle", state: " is-error" };
        if (type === "system") return { icon: "bi-gear", state: " is-system" };
        return { icon: "bi-info-circle", state: "" };
    }

    function isApiSuccess(data) {
        return !!data && (data.ok === true || data.success === true);
    }

    function updateTopbarMessageBadge(count) {
        var nextCount = Number(count);
        if (!Number.isFinite(nextCount) || nextCount < 0) {
            return;
        }

        if (window.publicTopbarRealtime && typeof window.publicTopbarRealtime.broadcastMessageBadgeCount === "function") {
            window.publicTopbarRealtime.broadcastMessageBadgeCount(nextCount);
            return;
        }

        if (window.publicTopbar && typeof window.publicTopbar.setMessageBadgeCount === "function") {
            window.publicTopbar.setMessageBadgeCount(nextCount);
        }
    }

    function normalizeNotificationToastType(type) {
        if (type === "success" || type === "warning" || type === "error" || type === "info") {
            return type;
        }
        if (type === "system") {
            return "info";
        }
        return "info";
    }

    function initNotificationMenu(root) {
        if (!root || root.dataset.publicNotifMenuReady === "1") {
            return;
        }
        root.dataset.publicNotifMenuReady = "1";

        var apiUrl = root.getAttribute("data-notif-api") || "";
        var readApiUrl = root.getAttribute("data-notif-read-api") || "";
        var notificationUrl = root.getAttribute("data-notif-url") || "";
        var toggle = root.querySelector("[data-notif-toggle]");
        var list = root.querySelector("#notifList") || root.querySelector("[data-notif-list]");
        var badge = root.querySelector("#notifBadge") || root.querySelector("[data-notif-badge]");
        var markAll = root.querySelector("[data-notif-mark-all]");
        var badgeEnabled = badge ? badge.getAttribute("data-notif-badge-enabled") !== "0" : true;
        var localNotificationSeenIds = new Set();
        var hasNotificationBaseline = false;
        var notificationsEnabled = root.getAttribute("data-notif-realtime-enabled") === "1";
        var notificationRequest = null;
        var notificationRefreshQueued = false;
        var preferenceRevision = 0;
        var preferencesPending = false;

        function updateNotificationBadge(count) {
            if (!badge) {
                return;
            }

            if (badgeEnabled === false) {
                badge.textContent = "0";
                badge.classList.remove("is-visible");
                return;
            }

            if (count > 0) {
                badge.textContent = count > 99 ? "99+" : String(count);
                badge.classList.add("is-visible");
            } else {
                badge.textContent = "0";
                badge.classList.remove("is-visible");
            }
        }

        function showNotificationToast(notification) {
            if (document.hidden || typeof window.showToast !== "function") {
                return;
            }
            if (document.querySelector('[data-messages-root]') && notification && notification.link) {
                try {
                    var messageLink = new URL(notification.link, window.location.href);
                    if (messageLink.origin === window.location.origin && Number(messageLink.searchParams.get('thread') || 0) > 0) return;
                } catch (error) {
                    // A malformed link should not interrupt the notification menu.
                }
            }

            var title = String(notification && notification.title || "").trim();
            var message = String(notification && notification.message || "").trim();
            var body = message || title || "Yeni bildiriminiz var.";
            var options = {
                type: normalizeNotificationToastType(notification && notification.type || "info"),
                message: body
            };

            if (title !== "" && message !== "") {
                options.title = "Bildirim";
                options.detail = message;
            }

            if (notification && (notification.link || notificationUrl)) {
                options.clickUrl = notification.link || notificationUrl;
                options.clickLabel = "Bildirimi aç";
            }

            window.showToast(options);
        }

        function detectIncomingNotifications(latest, allowToast) {
            var realtime = window.publicTopbarRealtime;
            allowToast = allowToast !== false && hasNotificationBaseline && !document.hidden
                && typeof window.showToast === "function" && realtime?.ownsNotificationSurface?.() !== false;

            latest.forEach(function (notification) {
                var notificationId = Number(notification && notification.id || 0);
                if (notificationId <= 0 || localNotificationSeenIds.has(notificationId)) {
                    return;
                }
                localNotificationSeenIds.add(notificationId);
                if (localNotificationSeenIds.size > 200) {
                    localNotificationSeenIds.delete(localNotificationSeenIds.values().next().value);
                }

                if (allowToast && !notification.is_read && realtime?.recordNotificationId?.(notificationId) !== false) {
                    showNotificationToast(notification);
                }
            });

            hasNotificationBaseline = true;
        }

        function renderNotifications(data) {
            if (!list || !isApiSuccess(data)) {
                return;
            }

            badgeEnabled = data.show_badge !== false;
            badge.setAttribute("data-notif-badge-enabled", badgeEnabled ? "1" : "0");
            updateNotificationBadge(data.show_badge === false ? 0 : data.unread_count);
            var latest = Array.isArray(data.latest) ? data.latest : [];
            var enabled = !data.disabled && !data.muted;
            detectIncomingNotifications(latest, notificationsEnabled && enabled && !preferencesPending);
            notificationsEnabled = enabled;
            preferencesPending = false;
            list.innerHTML = "";

            if (data.disabled || data.muted) {
                list.appendChild(createState(
                    data.disabled ? "bi bi-bell-slash" : "bi bi-volume-mute",
                    data.disabled ? "Bildirim merkezi kapalı" : "Bildirimler sessize alındı"
                ));
                return;
            }

            if (latest.length === 0) {
                list.appendChild(createState("bi bi-inbox", "Bildirim yok"));
                return;
            }

            latest.forEach(function (notification) {
                var iconState = getIconState(notification.type);
                var item = document.createElement("a");
                item.href = notification.link ? notification.link : notificationUrl;
                item.className = "notif-item " + (notification.is_read ? "" : "unread"); item.setAttribute("data-notif-open","true"); item.setAttribute("data-id",notification.id);

                var iconWrap = document.createElement("div");
                iconWrap.className = "notif-item-icon" + iconState.state;

                var iconEl = document.createElement("i");
                iconEl.className = "bi " + iconState.icon;
                iconWrap.appendChild(iconEl);

                var content = document.createElement("div");
                content.className = "notif-item-content";

                var title = document.createElement("div");
                title.className = "notif-item-title";
                title.textContent = notification.title || "";

                var message = document.createElement("div");
                message.className = "notif-item-msg";
                message.textContent = notification.message || "";

                content.appendChild(title);
                content.appendChild(message);
                item.appendChild(iconWrap);
                item.appendChild(content);

                if (!notification.is_read && data.auto_mark_on_open !== false) {
                    item.addEventListener("click", function (event) {
                        if (preferencesPending || event.defaultPrevented || event.button !== 0
                            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                            return;
                        }
                        event.preventDefault();

                        var formData = new FormData();
                        formData.append("_token", getCsrfToken());
                        formData.append("id", notification.id);

                        fetchJson(readApiUrl, {
                            method: "POST",
                            body: formData,
                            credentials: "same-origin",
                            headers: {
                                "Accept": "application/json",
                                "X-Requested-With": "XMLHttpRequest"
                            }
                        })
                        .then(function (data) {
                            if (!isApiSuccess(data)) {
                                throw new Error(data && data.message ? data.message : "Bildirimler güncellenemedi.");
                            }
                            if (typeof data.unread_count !== "undefined") {
                                updateNotificationBadge(Number(data.unread_count || 0));
                            }
                            if (typeof data.messages_unread_count !== "undefined") {
                                updateTopbarMessageBadge(data.messages_unread_count);
                            }
                            return data;
                        })
                        .then(function () {
                            window.location.href = item.href;
                        })
                        .catch(function (error) {
                            notifyError(error, "Bildirimler güncellenemedi.");
                            window.location.href = item.href;
                        });
                    });
                }

                list.appendChild(item);
            });
        }

        function fetchNotifications(options) {
            if (!apiUrl) {
                return Promise.resolve();
            }
            if (options?.preferencesChanged) {
                preferenceRevision++;
                preferencesPending = true;
            }
            if (notificationRequest) {
                notificationRefreshQueued = true;
                return notificationRequest;
            }

            var revision = preferenceRevision;
            var requestUrl = new URL(apiUrl, window.location.href);
            var messagesRoot = document.querySelector('[data-messages-root]');
            if (messagesRoot && !document.hidden) {
                requestUrl.searchParams.set('active_thread_id', messagesRoot.getAttribute('data-active-thread-id') || '0');
            }
            notificationRequest = fetchJson(requestUrl.toString(), {
                cache: 'no-store',
                notifyError: false,
                credentials: "same-origin",
                headers: {
                    "Accept": "application/json",
                    "X-Requested-With": "XMLHttpRequest"
                }
            })
                .then(function (data) {
                    if (revision === preferenceRevision) renderNotifications(data);
                })
                .catch(function () {
                    if (revision === preferenceRevision && list) {
                        list.innerHTML = "";
                        list.appendChild(createState("bi bi-exclamation-triangle", "Bildirimler yüklenemedi"));
                    }
                })
                .finally(function () {
                    notificationRequest = null;
                    if (notificationRefreshQueued) {
                        notificationRefreshQueued = false;
                        return fetchNotifications();
                    }
                });
            return notificationRequest;
        }

        function markAllNotificationsAsRead(event) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
                if (typeof event.stopImmediatePropagation === "function") {
                    event.stopImmediatePropagation();
                }
            }

            var previousBadge = badge ? badge.textContent || "0" : "0";
            if (list) {
                list.querySelectorAll(".notif-item.unread").forEach(function (item) {
                    item.classList.remove("unread");
                });
            }
            updateNotificationBadge(0);

            var formData = new FormData();
            formData.append("_token", getCsrfToken());
            formData.append("id", "all");

            fetchJson(readApiUrl, {
                method: "POST",
                body: formData,
                credentials: "same-origin",
                headers: {
                    "Accept": "application/json",
                    "X-Requested-With": "XMLHttpRequest"
                }
            })
                .then(function (data) {
                    if (!isApiSuccess(data)) {
                        throw new Error(data.message || "Bildirimler güncellenemedi.");
                    }
                    window.showToast("Bildirimler okundu olarak işaretlendi.", "success");
                    if (typeof data.messages_unread_count !== "undefined") {
                        updateTopbarMessageBadge(data.messages_unread_count);
                    }
                    if (window.publicTopbar && typeof window.publicTopbar.refreshMessages === "function") {
                        window.publicTopbar.refreshMessages();
                    }
                    fetchNotifications();
                    if (notificationUrl) {
                        var currentPath = new URL(window.location.href).pathname.replace(/\/+$/, "");
                        var notificationPath = new URL(notificationUrl, window.location.origin).pathname.replace(/\/+$/, "");
                        if (currentPath === notificationPath) {
                            window.location.reload();
                        }
                    }
                })
                .catch(function (error) {
                    updateNotificationBadge(parseInt(previousBadge.replace(/\D/g, ""), 10) || 0);
                    fetchNotifications();
                    notifyError(error, "Bildirimler guncellenemedi.");
                });
        }

        if (toggle) {
            toggle.addEventListener("click", function (e) {
                if (e) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                var show = !root.classList.contains("show");
                document.querySelectorAll(".notif-dropdown.show, [data-messages-dropdown].show").forEach(function (el) {
                    if (el !== root) {
                        el.classList.remove("show");
                    }
                });
                root.classList.toggle("show", show);
                toggle.setAttribute("aria-expanded", show ? "true" : "false");
                if (show) {
                    fetchNotifications();
                }
            });
        }

        if (markAll) {
            markAll.addEventListener("click", markAllNotificationsAsRead);
        }

        document.addEventListener("click", function (event) {
            if (root.classList.contains("show") && !root.contains(event.target)) {
                root.classList.remove("show");
                if (toggle) {
                    toggle.setAttribute("aria-expanded", "false");
                }
            }
        });

        function incrementNotificationBadge(by) {
            if (!badge) return;
            if (badgeEnabled === false) {
                updateNotificationBadge(0);
                return;
            }
            var currentText = badge.textContent || "0";
            var current = parseInt(currentText.replace(/\D/g, ""), 10) || 0;
            var next = Math.max(1, current + (typeof by === "number" ? by : 1));
            updateNotificationBadge(next);
        }

        fetchNotifications();
        window.updateNotificationBadge = updateNotificationBadge;
        window.fetchNotifications = fetchNotifications;
        window.publicTopbar = window.publicTopbar || {};
        window.publicTopbar.refreshNotifications = fetchNotifications;
        window.publicTopbar.isNotificationMenuEnabled = function () { return notificationsEnabled && !preferencesPending; };
        window.publicTopbar.updateNotificationBadge = updateNotificationBadge;
        window.publicTopbar.incrementNotificationBadge = incrementNotificationBadge;
    }

    function initAll() {
        document.querySelectorAll("[data-notif-dropdown]").forEach(initNotificationMenu);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initAll);
    } else {
        initAll();
    }
})();
