(function () {
    'use strict';
    var box = document.querySelector('[data-payment-handoff]');
    if (!box) return; // Native QR and JSAPI are interactive payment screens.
    var form = box.querySelector('form');
    var button = box.querySelector('[data-payment-continue]');
    var title = box.querySelector('[data-payment-title]');
    var message = box.querySelector('[data-payment-message]');
    if (!button || !title || !message) return;
    var timer, autoTimer, busy = false, cancelAuto = false;
    function idle(text) {
        clearTimeout(timer);
        busy = false;
        button.disabled = false;
        box.dataset.waiting = 'false';
        title.textContent = '继续付款';
        message.textContent = text;
    }
    async function start(event) {
        if (event) event.preventDefault();
        if (busy) return;
        busy = true;
        button.disabled = true;
        box.dataset.waiting = 'true';
        title.textContent = '正在核对付款状态';
        message.textContent = '请稍候。';
        if (typeof window.sscnCheckPayment !== 'function') {
            idle('暂时无法核对付款状态，请刷新页面后重试。');
            return;
        }
        var paid = await window.sscnCheckPayment();
        if (paid === true) return;
        if (!event && cancelAuto) { busy = false; return; }
        if (paid !== false) {
            idle('暂时无法确认付款结果。如果已经付款，请勿重复支付，稍后重试查询。');
            return;
        }
        busy = true;
        button.disabled = true;
        title.textContent = '正在前往' + box.dataset.provider;
        message.textContent = '请稍候，支付页面即将打开。';
        clearTimeout(timer);
        timer = setTimeout(function () {
            idle('支付页面打开较慢。如未进入支付页面，请点击继续支付。');
        }, 10000);
        try {
            // Same signed form/prepay URL: no new order and no client-side paid state.
            if (form) HTMLFormElement.prototype.submit.call(form);
            else window.location.assign(button.href);
        } catch (error) {
            idle('未能打开支付页面，请点击继续支付重试。');
        }
    }
    window.addEventListener('sscn-payment-state', function (event) {
        if (event.detail === 'checking') {
            clearTimeout(timer);
            title.textContent = '正在核对付款结果';
            message.textContent = '请稍候，无需再次付款。';
            button.disabled = true;
        } else if (event.detail === 'paid') {
            clearTimeout(timer);
            title.textContent = '支付成功';
            message.textContent = '正在打开订单详情。';
            button.disabled = true;
        } else if (event.detail === 'unknown') {
            idle('暂时无法确认付款结果。如果已经付款，请勿重复支付，稍后重试查询。');
        } else {
            idle('暂未确认付款结果。如果已经付款，可点击下方“查询支付结果”。');
        }
    });
    window.addEventListener('sscn-payment-query', function () {
        cancelAuto = true;
        clearTimeout(autoTimer);
    });
    if (form) form.addEventListener('submit', start);
    else button.addEventListener('click', start);
    // Let the waiting screen paint before leaving; do not wait for images to load.
    autoTimer = setTimeout(start, 150);
    window.addEventListener('pagehide', function () { clearTimeout(autoTimer); clearTimeout(timer); });
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            clearTimeout(autoTimer);
            title.textContent = '正在核对付款结果';
            message.textContent = '请稍候，无需再次付款。';
            button.disabled = true;
            if (window.sscnCheckPayment) window.sscnCheckPayment();
        }
    });
}());
