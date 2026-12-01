(function () {
    'use strict';
    var cfg = window.sscnSync;
    if (!cfg) return;
    var cookie = 'sscn_payment_sync', storage = 'sscn-payment-confirmed';
    var timer, flight, finishing, expires = 0, observed = '', stopped = '', reloading = false, panel;
    function token() {
        var match = document.cookie.match(/(?:^|;\s*)sscn_payment_sync=([a-f0-9]{48})(?:;|$)/);
        return match ? match[1] : '';
    }
    function clear(value) {
        if (token() === value) document.cookie = cookie + '=; Max-Age=0; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        stopped = value;
        clearTimeout(timer);
    }
    function notice(text, query) {
        if (!panel) {
            panel = document.createElement('section');
            panel.className = 'sscn-sync-notice';
            panel.setAttribute('aria-label', '付款状态');
            document.body.appendChild(panel);
        }
        panel.replaceChildren();
        var message = document.createElement('p');
        message.setAttribute('role','status');
        message.textContent = text;
        panel.appendChild(message);
        if (query) {
            var button = document.createElement('button');
            button.type = 'button'; button.textContent = '查询支付结果';
            button.addEventListener('click', function () { check(true); });
            panel.appendChild(button);
        }
        var close = document.createElement('button');
        close.type = 'button'; close.textContent = '关闭';
        close.addEventListener('click', function () { panel.remove(); panel = null; });
        panel.appendChild(close);
    }
    function readDone() {
        try { return JSON.parse(localStorage.getItem(storage) || 'null'); } catch (_) { return null; }
    }
    function validDone(done) { return done && done.actor === cfg.actor && done.until > Date.now(); }
    function reloadPaid(value, number) {
        if (reloading) return;
        reloading = true;
        try { sessionStorage.setItem(storage, JSON.stringify({actor: cfg.actor, number: number, until: Date.now()+60000})); } catch (_) {}
        clear(value);
        window.location.reload(); // Fresh server HTML updates every order/card/header consistently.
    }
    async function request(value, ack) {
        var control = new AbortController(), timeout = setTimeout(function () { control.abort(); }, 12000);
        try {
            var response = await fetch(cfg.url, {method:'POST', credentials:'same-origin', cache:'no-store', signal:control.signal,
                body:new URLSearchParams({action:'sscn_payment_sync',nonce:cfg.nonce,token:value,ack:ack?'1':'0'})});
            if (response.status === 403) return {state:'session_changed'};
            var data = await response.json();
            if (!response.ok || !data.success || !data.data) throw Error('Unconfirmed');
            return data.data;
        } finally { clearTimeout(timeout); }
    }
    async function finish(value, result, navigate) {
        if (finishing) return finishing;
        finishing = (async function () {
            var ack = await request(value, true);
            if (ack.state !== 'paid' && ack.state !== 'stop') return;
            // A newer payment or account must not be cleared/refreshed by this result.
            if (token() !== value) return;
            try { localStorage.setItem(storage, JSON.stringify({actor:cfg.actor,token:value,number:result.number,until:Date.now()+60000})); } catch (_) {}
            clear(value);
            if (navigate && Number(cfg.displayed) !== Number(result.order)) reloadPaid(value,result.number);
        }());
        try { await finishing; } finally { finishing = null; }
    }
    function schedule() {
        clearTimeout(timer);
        var value = token();
        if (!reloading && value && value !== stopped && !document.hidden && (!expires || Date.now()/1000 < expires)) timer = setTimeout(check,8000);
    }
    async function run(value, manual) {
        observed = value;
        if (manual) notice('正在查询付款结果，请稍候。', false);
        try {
            var result = await request(value,false);
            if (token() !== value) return;
            expires = result.expires || expires;
            if (result.state === 'paid') { await finish(value,result,true); return; }
            if (result.state === 'session_changed') { stopped = value; clearTimeout(timer); return; }
            if (result.state === 'stop') { clear(value); if(panel){panel.remove();panel=null;} return; }
            if (manual) notice(result.state === 'unknown' ? '暂时无法确认付款结果，请稍后查询。请勿重复付款。' : '暂未确认收款。如果已付款，请稍后再次查询。', true);
            else if (!panel) notice('正在确认本次付款结果。如果已付款，请勿重复支付。', true);
        } catch (_) {
            if (manual) notice('暂时无法查询，请检查网络后重试。请勿重复付款。', true);
        } finally { flight = null; schedule(); }
    }
    function check(manual) {
        clearTimeout(timer);
        if (reloading || document.hidden) return;
        var value = token(), done = readDone();
        if (!value) {
            if (observed && validDone(done) && done.token === observed) reloadPaid(observed,done.number);
            return;
        }
        if (value === stopped) return;
        if (value !== observed) expires = 0;
        // The receipt already owns querying and navigation; do not duplicate it.
        if (window.sscnPayment) return;
        if (flight) return flight;
        flight = run(value,manual === true); return flight;
    }
    // Existing successful receipt flow acknowledges the same marker before redirecting.
    window.sscnPaymentSyncResolved = async function (order) {
        var value = token();
        if (!value) return;
        try {
            var result = await request(value,false);
            if (result.state === 'paid' && Number(result.order) === Number(order)) await finish(value,result,false);
        } catch (_) {} // Never block a confirmed receipt redirect on the compensator.
    };
    function resume() { check(false); }
    document.addEventListener('visibilitychange', function () { if(document.hidden)clearTimeout(timer);else resume(); });
    for (var name of ['pageshow','focus','online']) window.addEventListener(name,resume);
    window.addEventListener('pagehide',function(){clearTimeout(timer);});
    window.addEventListener('storage',function(event){if(event.key===storage)resume();});
    function start() {
        try {
            var done = JSON.parse(sessionStorage.getItem(storage)||'null');
            sessionStorage.removeItem(storage);
            if(validDone(done)) notice('订单 #'+done.number+' 支付成功。',false);
        } catch (_) {}
        resume();
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
}());
