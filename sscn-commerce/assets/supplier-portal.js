(function () {
    'use strict';
    document.querySelectorAll('[data-supply-copy]').forEach(function (button) {
        button.hidden = false;
        button.addEventListener('click', async function () {
            try {
                await navigator.clipboard.writeText(button.getAttribute('data-supply-copy'));
                button.textContent = '已复制收货信息';
            } catch (error) {
                button.textContent = '请长按上方收货信息复制';
            }
        });
    });
}());
