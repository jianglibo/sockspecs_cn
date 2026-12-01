(function () {
    'use strict';
    var timer, flight, paid = false;
    var panel = document.querySelector('[data-payment-result]');
    var button = panel && panel.querySelector('[data-payment-query]');
    var message = panel && panel.querySelector('[data-payment-result-message]');
    function notify(state) {
        if (button && message) {
            button.disabled = state === 'checking' || state === 'paid';
            button.textContent = state === 'checking' ? '正在查询…' : '查询支付结果';
            panel.setAttribute('aria-busy', state === 'checking' ? 'true' : 'false');
            message.textContent = {
                checking: '正在查询付款结果，请稍候。',
                paid: '支付成功，正在打开订单详情。',
                pending: '暂未确认付款结果。如果已付款，请稍后再次查询，无需重复支付。',
                unknown: '暂时无法查询付款结果，请重试。如果已付款，请勿重复支付。'
            }[state];
        }
        window.dispatchEvent(new CustomEvent('sscn-payment-state', {detail: state}));
    }
    function schedule() {
        clearTimeout(timer);
        if (!paid && !document.hidden && Date.now() / 1000 < window.sscnPayment.expires + 3600) timer = setTimeout(check, 8000);
    }
    async function run() {
        notify('checking');
        var controller = new AbortController();
        var timeout = setTimeout(function () { controller.abort(); }, 12000);
        try {
            var body = new URLSearchParams({action: 'sscn_payment_status',
                order_id: window.sscnPayment.order_id, key: window.sscnPayment.key});
            var response = await fetch(window.sscnPayment.url, {method: 'POST', body: body,
                credentials: 'same-origin', cache: 'no-store', signal: controller.signal});
            var result = await response.json();
            if (!response.ok || !result.success || typeof result.data.paid !== 'boolean') throw Error('Unconfirmed');
            paid = result.data.paid;
            notify(paid ? 'paid' : 'pending');
            if (paid) {
                if (window.sscnPaymentSyncResolved) window.sscnPaymentSyncResolved(window.sscnPayment.order_id);
                var redirect = new URL(result.data.redirect, window.location.href);
                if (redirect.origin === window.location.origin) window.location.replace(redirect.href);
            }
            return paid;
        } catch (error) {
            notify('unknown');
            return null; // A failed query is never proof of nonpayment.
        } finally {
            clearTimeout(timeout);
            flight = null;
            schedule();
        }
    }
    function check() {
        clearTimeout(timer);
        if (paid) return Promise.resolve(true);
        if (flight) return flight;
        flight = run();
        return flight;
    }
    window.sscnCheckPayment = check;
    if (button) {
        button.hidden = false;
        button.addEventListener('click', function () {
            window.dispatchEvent(new CustomEvent('sscn-payment-query'));
            check();
        });
    }
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) clearTimeout(timer); else check();
    });
    window.addEventListener('pageshow', check);
    window.addEventListener('focus', check);
    window.addEventListener('online', check);
    window.addEventListener('pagehide', function () { clearTimeout(timer); });
    timer = setTimeout(check, 3000);
}());
