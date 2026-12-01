const fs = require('fs'), vm = require('vm'), assert = require('assert/strict');
const source = fs.readFileSync('sscn-commerce/assets/jsapi.js', 'utf8');
function setup({ready = true, hidden = false, throws = false} = {}) {
    const events = {}, docEvents = {}, clicks = {}, callbacks = [];
    const button = {addEventListener: (k, f) => clicks[k] = f}, message = {};
    let calls = 0, queries = 0;
    const bridge = {invoke(method, args, callback) {
        assert.equal(method, 'getBrandWCPayRequest'); calls++;
        if (throws) throw Error('bridge failure');
        callbacks.push(callback);
    }};
    const document = {hidden, getElementById: id => id === 'sscn-jsapi-pay' ? button : message,
        addEventListener: (k, f) => docEvents[k] = f};
    const window = {sscnJsapi: {}, addEventListener: (k, f) => events[k] = f,
        sscnCheckPayment: () => queries++};
    if (ready) window.WeixinJSBridge = bridge;
    vm.runInNewContext(source, {window, document});
    return {window, document, bridge, button, message, events, docEvents, clicks, callbacks,
        calls: () => calls, queries: () => queries};
}
let t = setup();
assert.equal(t.calls(), 1); assert.equal(t.button.disabled, true);
t.clicks.click(); t.docEvents.WeixinJSBridgeReady(); assert.equal(t.calls(), 1);
t.callbacks[0]({err_msg: 'get_brand_wcpay_request:cancel'});
assert.equal(t.button.disabled, false); assert.equal(t.queries(), 1);
t.docEvents.visibilitychange(); t.docEvents.WeixinJSBridgeReady(); assert.equal(t.calls(), 1);
t.clicks.click(); assert.equal(t.calls(), 2);
t.callbacks[1]({err_msg: 'get_brand_wcpay_request:ok'});
assert.equal(t.button.disabled, true); assert.equal(t.queries(), 2);
t.events['sscn-payment-state']({detail: 'pending'}); t.clicks.click(); assert.equal(t.calls(), 2);
t.events['sscn-payment-state']({detail: 'paid'}); assert.match(t.message.textContent, /支付成功/);
t = setup({ready: false}); assert.equal(t.calls(), 0);
t.window.WeixinJSBridge = t.bridge; t.docEvents.WeixinJSBridgeReady(); assert.equal(t.calls(), 1);
t = setup({hidden: true}); assert.equal(t.calls(), 0);
t.document.hidden = false; t.docEvents.visibilitychange(); assert.equal(t.calls(), 1);
t.callbacks[0]({err_msg: 'get_brand_wcpay_request:fail'});
t.docEvents.visibilitychange(); assert.equal(t.calls(), 1); t.clicks.click(); assert.equal(t.calls(), 2);
t = setup({throws: true}); assert.equal(t.button.disabled, false);
t.docEvents.WeixinJSBridgeReady(); assert.equal(t.calls(), 1); t.clicks.click(); assert.equal(t.calls(), 2);
t = setup({ready: false}); t.events['sscn-payment-state']({detail: 'paid'});
t.window.WeixinJSBridge = t.bridge; t.docEvents.WeixinJSBridgeReady(); assert.equal(t.calls(), 0);
console.log('PASS: JSAPI auto-start, delayed bridge, foreground only, no duplicate/reopen after cancellation, manual retry, failure recovery and server-confirmed success.');
