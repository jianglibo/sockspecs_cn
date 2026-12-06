(function () {
    document.querySelectorAll('[data-wechat-copy]').forEach(button => {
        button.addEventListener('click', async () => {
            const field = button.closest('.sscn-wechat-copy-row').querySelector('input');
            const status = button.closest('.sscn-mobile-wechat').querySelector('[role="status"]');
            try {
                if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
                await navigator.clipboard.writeText(field.value);
                status.textContent = '已复制，请打开微信搜索。';
            } catch (_) {
                field.focus(); field.select(); field.setSelectionRange(0, field.value.length);
                status.textContent = '请长按已选文字复制，再打开微信搜索。';
            }
        });
    });
}());
