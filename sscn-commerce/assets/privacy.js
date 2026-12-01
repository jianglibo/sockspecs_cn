/* Explicit, browser-local analytics consent. No request is made by this file. */
(function () {
    'use strict';
    var key = 'sscn_analytics_consent_v1';
    var lifetime = 180 * 24 * 60 * 60 * 1000;
    var active = false;
    var timer;
    var message = '';
    function preference() {
        try {
            var p = JSON.parse(window.localStorage.getItem(key));
            if (p && p.version === 1 && typeof p.savedAt === 'number' && p.savedAt <= Date.now() &&
                p.savedAt > Date.now() - lifetime && (p.enabled === true || p.enabled === false)) { return p; }
        } catch (e) { /* Unavailable or invalid storage leaves tracking off. */ }
        return null;
    }
    function render() {
        document.querySelectorAll('[data-sscn-privacy]').forEach(function (box) {
            box.querySelector('[data-privacy-status]').textContent = message || (active ? '可选访问统计已开启，可随时关闭。' : '可选访问统计已关闭。');
            box.querySelectorAll('[data-privacy-choice]').forEach(function (button) {
                button.disabled = false;
                button.setAttribute('aria-pressed', String((button.dataset.privacyChoice === 'on') === active));
            });
        });
    }
    function sync() {
        var p = preference();
        var next = Boolean(p && p.enabled);
        window._paq = window._paq || [];
        if (next !== active) {
            window._paq.push([next ? 'setConsentGiven' : 'forgetConsentGiven']);
            active = next;
        }
        clearTimeout(timer);
        // Re-check while a tab remains open; avoid setTimeout's 32-bit overflow.
        if (next) { timer = setTimeout(sync, Math.min(60000, Math.max(1, p.savedAt + lifetime - Date.now()))); }
        render();
    }
    sync();
    document.addEventListener('DOMContentLoaded', render);
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-privacy-choice]');
        if (!button || !button.closest('[data-sscn-privacy]')) { return; }
        var enabled = button.dataset.privacyChoice === 'on';
        message = '';
        try {
            window.localStorage.setItem(key, JSON.stringify({ version: 1, enabled: enabled, savedAt: Date.now() }));
            sync();
        } catch (e) {
            // Fail closed even if consent had been granted before storage became unavailable.
            window._paq.push(['forgetConsentGiven']);
            active = false;
            clearTimeout(timer);
            message = '浏览器无法保存此选择，访问统计保持关闭。';
            render();
        }
    });
    window.addEventListener('storage', function (event) {
        if (event.key === key || event.key === null) { message = ''; sync(); }
    });
    window.addEventListener('pageshow', sync);
}());
