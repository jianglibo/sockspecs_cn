const fs = require('fs'), vm = require('vm'), assert = require('assert');
let click, invoked = 0, queries = 0;
const events = {}, docEvents = {};
const button = {disabled: false, addEventListener: (name, fn) => {click = fn;}}, message = {textContent: ''};
const context = {window: {sscnJsapi: {appId: 'fixture'},
    addEventListener: (name, fn) => events[name] = fn, sscnCheckPayment: () => queries++},
    document: {hidden: false, getElementById: id => id === 'sscn-jsapi-pay' ? button : message,
        addEventListener: (name, fn) => docEvents[name] = fn}};
vm.runInNewContext(fs.readFileSync('sscn-commerce/assets/jsapi.js', 'utf8'), context);
click(); assert(message.textContent.includes('等待微信')); assert.equal(invoked, 0);
context.window.WeixinJSBridge = {invoke: (name, data, callback) => {
    invoked++; assert.equal(name, 'getBrandWCPayRequest'); assert(button.disabled);
    callback({err_msg: 'get_brand_wcpay_request:cancel'});
}};
docEvents.WeixinJSBridgeReady(); assert.equal(invoked, 1); assert(!button.disabled); assert(message.textContent.includes('取消'));
docEvents.WeixinJSBridgeReady(); docEvents.visibilitychange(); assert.equal(invoked, 1);
context.window.WeixinJSBridge.invoke = (name, data, callback) => {
    invoked++; callback({err_msg: 'get_brand_wcpay_request:ok'});
};
click(); assert.equal(invoked, 2); assert(button.disabled); assert(message.textContent.includes('确认付款结果')); assert.equal(queries, 2);
click(); assert.equal(invoked, 2);
events['sscn-payment-state']({detail: 'paid'}); assert(message.textContent.includes('支付成功'));
console.log('PASS: JSAPI waits for WeChat, starts on readiness, handles cancellation/retry and blocks repeat payment while confirming.');
