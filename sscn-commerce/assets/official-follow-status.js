(() => {
    'use strict';
    document.querySelectorAll('.sscn-follow-status').forEach(root => {
        const button = root.querySelector('.sscn-follow-status-refresh');
        if (!button) return;
        const label = root.querySelector('.sscn-follow-status-label');
        const time = root.querySelector('.sscn-follow-status-time');
        button.hidden = false;
        button.addEventListener('click', async () => {
            button.disabled = true; label.textContent = '正在查询…'; time.textContent = '';
            try {
                const body = new URLSearchParams({action: 'sscn_official_follow_status', supplier: root.dataset.supplier, user: root.dataset.user, nonce: root.dataset.nonce});
                const response = await fetch(root.dataset.endpoint, {method: 'POST', credentials: 'same-origin', body});
                const result = await response.json();
                if (!response.ok || !result.success || !result.data || typeof result.data.label !== 'string') throw new Error('query');
                label.textContent = result.data.label; time.textContent = result.data.checked || '';
            } catch (_) { label.textContent = '查询失败，请稍后重试；若登录已过期，请重新登录。'; }
            finally { button.disabled = false; }
        });
    });
})();
