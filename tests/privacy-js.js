const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('sscn-commerce/assets/privacy.js', 'utf8');
const now = Date.now();
function setup(saved, broken = false) {
    const calls = [['requireConsent']];
    const events = {};
    const storage = { value: saved ? JSON.stringify(saved) : null, getItem() { if (broken) throw Error(); return this.value; }, setItem(k, v) { if (broken) throw Error(); this.value = v; } };
    const window = { _paq: calls, localStorage: storage, addEventListener: (k, cb) => { events[k] = cb; } };
    const document = { querySelectorAll: () => [], addEventListener: (k, cb) => { events[k] = cb; } };
    vm.runInNewContext(source, { window, document, Date, Boolean, JSON, String, Math, setTimeout: () => 1, clearTimeout() {} });
    return { calls, events, storage, click(on) { const b = { dataset: { privacyChoice: on ? 'on' : 'off' }, closest: () => true }; events.click({ target: { closest: () => b } }); } };
}
let s = setup(); assert.equal(s.calls.length, 1);
s.click(true); assert.equal(s.calls.at(-1)[0], 'setConsentGiven');
s.click(false); assert.equal(s.calls.at(-1)[0], 'forgetConsentGiven');
s = setup({ version: 1, enabled: true, savedAt: now }); assert.equal(s.calls.at(-1)[0], 'setConsentGiven');
s.storage.value = null; s.events.storage({ key: null }); assert.equal(s.calls.at(-1)[0], 'forgetConsentGiven');
for (const savedAt of [now - 181 * 86400000, now + 86400000]) { assert.equal(setup({ version: 1, enabled: true, savedAt }).calls.length, 1); }
s = setup(null, true); s.click(true); assert.equal(s.calls.at(-1)[0], 'forgetConsentGiven');
assert.equal(setup({ version: 1, enabled: 'true', savedAt: now }).calls.length, 1);
console.log('Privacy consent: default off, opt-in, withdrawal, cross-tab removal, expiry, invalid data and storage failure passed.');
