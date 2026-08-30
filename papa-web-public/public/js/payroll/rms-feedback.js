(function (window, document) {
    'use strict';

    const storageKey = 'papa:rms-feedback-pending';
    const rmsPathPattern = /\/(?:rules|components|add-components|rate-settings|rate-key-catalog|tax|rms)(?:\/|$)/i;

    function resolveType(message, requestedType) {
        if (requestedType) {
            return requestedType;
        }

        const normalized = String(message || '').toLowerCase();
        if (normalized.includes('berhasil')) {
            return 'success';
        }
        if (/gagal|kesalahan|tidak valid|berakhir|kedaluwarsa/.test(normalized)) {
            return 'error';
        }
        return 'info';
    }

    function ensureStyles() {
        if (document.getElementById('rms-feedback-styles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'rms-feedback-styles';
        style.textContent = `
            .rms-feedback-stack{position:fixed;top:18px;right:18px;z-index:11000;display:grid;gap:10px;width:min(390px,calc(100vw - 36px))}
            .rms-feedback{display:flex;align-items:flex-start;gap:10px;padding:13px 14px;border-radius:10px;background:#fff;color:#263238;box-shadow:0 12px 35px rgba(15,23,42,.18);border-left:5px solid #3b82f6;font-size:14px;line-height:1.45}
            .rms-feedback--success{border-left-color:#16a34a}.rms-feedback--error{border-left-color:#dc2626}.rms-feedback--warning{border-left-color:#d97706}
            .rms-feedback__message{flex:1}.rms-feedback__close{appearance:none;border:0;background:transparent;color:#64748b;font-size:20px;line-height:1;cursor:pointer;padding:0}
        `;
        document.head.appendChild(style);
    }

    function ensureContainer() {
        let container = document.getElementById('rms-feedback-stack');
        if (!container) {
            container = document.createElement('div');
            container.id = 'rms-feedback-stack';
            container.className = 'rms-feedback-stack';
            container.setAttribute('aria-live', 'polite');
            document.body.appendChild(container);
        }
        return container;
    }

    function show(message, requestedType = '', persistForNavigation = true) {
        const text = String(message || '').trim();
        if (!text) {
            return;
        }

        if (!document.body) {
            document.addEventListener('DOMContentLoaded', () => show(text, requestedType, persistForNavigation), { once: true });
            return;
        }

        const type = resolveType(text, requestedType);
        ensureStyles();
        const toast = document.createElement('div');
        toast.className = `rms-feedback rms-feedback--${type}`;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

        const messageElement = document.createElement('div');
        messageElement.className = 'rms-feedback__message';
        messageElement.textContent = text;

        const closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.className = 'rms-feedback__close';
        closeButton.setAttribute('aria-label', 'Tutup notifikasi');
        closeButton.textContent = '×';
        closeButton.addEventListener('click', () => toast.remove());

        toast.append(messageElement, closeButton);
        ensureContainer().appendChild(toast);

        if (persistForNavigation) {
            try {
                sessionStorage.setItem(storageKey, JSON.stringify({ message: text, type }));
            } catch (errorObject) {
                // Storage may be unavailable in hardened/private browser contexts.
            }
        }

        window.setTimeout(() => {
            toast.remove();
            try {
                const pending = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
                if (pending?.message === text) {
                    sessionStorage.removeItem(storageKey);
                }
            } catch (errorObject) {
                // Ignore unavailable or malformed session storage.
            }
        }, type === 'error' ? 6500 : 4500);
    }

    function restorePendingMessage() {
        try {
            const pending = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
            sessionStorage.removeItem(storageKey);
            if (pending?.message) {
                show(pending.message, pending.type, false);
            }
        } catch (errorObject) {
            // Ignore unavailable or malformed session storage.
        }
    }

    window.RmsFeedback = { show };

    if (rmsPathPattern.test(window.location.pathname)) {
        window.alert = (message) => show(message);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', restorePendingMessage, { once: true });
    } else {
        restorePendingMessage();
    }
})(window, document);
