(function () {
    'use strict';
    const button = document.getElementById('sscn-jsapi-pay');
    const message = document.getElementById('sscn-payment-message');
    if (!button || !message || !window.sscnJsapi) return;
    let started = false, busy = false, confirming = false, paid = false;
    function pay() {
        if (busy || confirming || paid || document.hidden) return;
        if (!window.WeixinJSBridge) {
            message.textContent = '正在等待微信支付就绪，请稍候。';
            return;
        }
        started = true;
        busy = true;
        button.disabled = true;
        message.textContent = '正在打开微信支付…';
        try {
            window.WeixinJSBridge.invoke('getBrandWCPayRequest', window.sscnJsapi, function (result) {
                busy = false;
                if (paid) return;
                confirming = !!result && result.err_msg === 'get_brand_wcpay_request:ok';
                button.disabled = confirming;
                message.textContent = confirming
                    ? '正在确认付款结果，请稍候，无需重复支付。'
                    : (result && result.err_msg === 'get_brand_wcpay_request:cancel'
                        ? '您已取消支付，可点击“继续支付”重试。'
                        : '未能完成支付，请点击“继续支付”重试。');
                // Only server confirmation can mark the order paid or redirect.
                if (window.sscnCheckPayment) window.sscnCheckPayment();
            });
        } catch (error) {
            busy = false;
            button.disabled = false;
            message.textContent = '未能打开微信支付，请点击“继续支付”重试。';
        }
    }
    function autoStart() {
        if (!started) pay();
    }
    button.addEventListener('click', pay);
    document.addEventListener('WeixinJSBridgeReady', autoStart);
    document.addEventListener('visibilitychange', autoStart);
    window.addEventListener('sscn-payment-state', function (event) {
        if (event.detail !== 'paid') return;
        paid = true;
        button.disabled = true;
        message.textContent = '支付成功，正在打开订单详情。';
    });
    autoStart();
}());
