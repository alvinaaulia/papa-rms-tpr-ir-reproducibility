/**
 * Toast pojok kanan bawah untuk notifikasi task (review & overdue) ke PM.
 */
(function () {
    "use strict";

    var STORAGE_KEY = "papa_task_toast_seen";
    var POLL_MS = 45000;
    var AUTO_DISMISS_MS = 9000;
    var MAX_VISIBLE = 3;
    var MAX_SEEN_STORED = 200;

    var host = null;
    var visibleCount = 0;
    var queue = [];
    var polling = false;

    function readSeenIds() {
        try {
            var raw = localStorage.getItem(STORAGE_KEY);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.map(String) : [];
        } catch (e) {
            return [];
        }
    }

    function writeSeenIds(ids) {
        var trimmed = ids.slice(-MAX_SEEN_STORED);
        localStorage.setItem(STORAGE_KEY, JSON.stringify(trimmed));
    }

    function markSeen(id) {
        var key = String(id);
        var ids = readSeenIds();
        if (ids.indexOf(key) === -1) {
            ids.push(key);
            writeSeenIds(ids);
        }
    }

    function isSeen(id) {
        return readSeenIds().indexOf(String(id)) !== -1;
    }

    function ensureHost() {
        if (host) {
            return host;
        }
        host = document.createElement("div");
        host.className = "papa-task-toast-host";
        host.setAttribute("aria-live", "polite");
        host.setAttribute("aria-relevant", "additions");
        document.body.appendChild(host);
        return host;
    }

    function dismissToast(el) {
        if (!el || el.classList.contains("papa-task-toast--out")) {
            return;
        }
        el.classList.add("papa-task-toast--out");
        visibleCount = Math.max(0, visibleCount - 1);
        setTimeout(function () {
            if (el.parentNode) {
                el.parentNode.removeChild(el);
            }
            processQueue();
        }, 280);
    }

    function processQueue() {
        while (visibleCount < MAX_VISIBLE && queue.length > 0) {
            showToast(queue.shift());
        }
    }

    function showToast(item) {
        if (!item || item.id == null) {
            return;
        }

        markSeen(item.id);
        ensureHost();

        var variant = item.variant === "warning" ? "warning" : "info";
        var toast = document.createElement("div");
        toast.className = "papa-task-toast papa-task-toast--" + variant;
        toast.setAttribute("role", "alert");

        var link = (item.link || "").toString();
        var inner;
        if (link) {
            inner = document.createElement("a");
            inner.href = link;
            inner.className = "papa-task-toast__link";
        } else {
            inner = document.createElement("div");
        }

        var title = document.createElement("div");
        title.className = "papa-task-toast__title";
        title.textContent = (item.title || "Notifikasi task").toString();

        var message = document.createElement("p");
        message.className = "papa-task-toast__message";
        message.textContent = (item.message || "").toString();

        inner.appendChild(title);
        inner.appendChild(message);

        if (item.time_label) {
            var time = document.createElement("div");
            time.className = "papa-task-toast__time";
            time.textContent = String(item.time_label);
            inner.appendChild(time);
        }

        var closeBtn = document.createElement("button");
        closeBtn.type = "button";
        closeBtn.className = "papa-task-toast__close";
        closeBtn.setAttribute("aria-label", "Tutup notifikasi");
        closeBtn.innerHTML = "&times;";
        closeBtn.addEventListener("click", function (event) {
            event.preventDefault();
            event.stopPropagation();
            dismissToast(toast);
        });

        toast.appendChild(inner);
        toast.appendChild(closeBtn);
        host.appendChild(toast);
        visibleCount += 1;

        setTimeout(function () {
            dismissToast(toast);
        }, AUTO_DISMISS_MS);
    }

    function enqueueNewItems(items) {
        if (!Array.isArray(items)) {
            return;
        }

        items.forEach(function (item) {
            if (!item || item.id == null || isSeen(item.id)) {
                return;
            }
            queue.push(item);
        });

        processQueue();
    }

    function fetchTaskToasts() {
        if (polling || typeof window.fetchWithAuth !== "function") {
            return Promise.resolve();
        }

        polling = true;

        return window
            .fetchWithAuth("/api/notifications/task-toasts?limit=10", {
                credentials: "same-origin",
            })
            .then(function (response) {
                return response.json();
            })
            .then(function (json) {
                if (json && json.status === "success" && Array.isArray(json.data)) {
                    enqueueNewItems(json.data);
                }
            })
            .catch(function () {
                /* abaikan error jaringan */
            })
            .finally(function () {
                polling = false;
            });
    }

    function init() {
        if (!document.querySelector(".notification-toggle")) {
            return;
        }

        fetchTaskToasts();
        setInterval(fetchTaskToasts, POLL_MS);
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }
})();
