(() => {
    'use strict';
    document.querySelectorAll('.sscn-supplier-user-picker').forEach(root => {
        const selected = root.querySelector('.sscn-supplier-user-selected');
        const search = root.querySelector('.sscn-supplier-user-search');
        const term = root.querySelector('input[type="search"]');
        const button = root.querySelector('.sscn-supplier-user-search-button');
        const results = root.querySelector('.sscn-supplier-user-results');
        const status = root.querySelector('.sscn-supplier-user-status');
        let request = 0;
        search.hidden = false;
        term.addEventListener('input', () => { request++; results.replaceChildren(); status.textContent = ''; button.disabled = false; });
        async function lookup() {
            const value = term.value.trim();
            const current = ++request;
            results.replaceChildren();
            if (value.length < 2) { status.textContent = '请输入至少两个字符，手机号请填写完整号码。'; return; }
            status.textContent = '正在搜索…'; button.disabled = true;
            try {
                const body = new URLSearchParams({action: 'sscn_supplier_user_search', supplier: root.dataset.supplier, nonce: root.dataset.nonce, term: value});
                const response = await fetch(root.dataset.endpoint, {method: 'POST', credentials: 'same-origin', body});
                const payload = await response.json();
                if (!response.ok || !payload.success || !Array.isArray(payload.data)) throw new Error('search');
                if (current !== request) return;
                status.textContent = payload.data.length ? (payload.data.length === 20 ? '显示前20个结果，可输入更完整的信息缩小范围。' : '请选择要关联的用户。') : '未找到用户。可尝试完整手机号、邮箱或用户名。';
                payload.data.forEach(user => {
                    const item = document.createElement('li');
                    const add = document.createElement('button');
                    add.type = 'button'; add.className = 'button'; add.textContent = '选择';
                    const label = document.createElement('span'); label.textContent = ' ' + user.label;
                    add.addEventListener('click', () => {
                        let checkbox = Array.from(selected.querySelectorAll('input')).find(input => input.value === String(user.id));
                        if (!checkbox) {
                            const line = document.createElement('p'); const text = document.createElement('label');
                            checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.name = 'sscn_supplier_users_selected[]'; checkbox.value = String(user.id);
                            text.append(checkbox, document.createTextNode(' ' + user.label)); line.append(text); selected.append(line);
                        }
                        checkbox.checked = true; checkbox.focus();
                        status.textContent = '已选中，请保存供应商使关联生效。';
                    });
                    item.append(add, label); results.append(item);
                });
            } catch (_) {
                if (current === request) status.textContent = '搜索失败，请重试；若页面已过期，请先保存更改再刷新。';
            } finally { if (current === request) button.disabled = false; }
        }
        button.addEventListener('click', lookup);
        term.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); lookup(); } });
    });
})();
