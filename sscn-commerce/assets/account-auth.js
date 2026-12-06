(function () {
    const loginCard = document.querySelector('.sscn-login-card');
    if (loginCard && loginCard.dataset.authView !== 'pending') {
        const panels = [...loginCard.querySelectorAll('[data-auth-panel]')];
        const title = document.querySelector('main > h1');
        function show(view, focus = false) {
            const panel = panels.find(el => el.dataset.authPanel === view);
            if (!panel) return false;
            loginCard.dataset.authView = view;
            panels.forEach(el => el.hidden = el !== panel);
            loginCard.querySelector('.sscn-login-methods').hidden = view === 'register';
            loginCard.querySelectorAll('.sscn-login-methods [data-auth-show]').forEach(link => {
                if (link.dataset.authShow === view) link.setAttribute('aria-current', 'true');
                else link.removeAttribute('aria-current');
            });
            for (const [selector, hide] of [['[data-auth-register-link]', view === 'register'], ['[data-auth-login-link]', view !== 'register'], ['[data-auth-privacy]', view === 'register']]) {
                const el = loginCard.querySelector(selector); if (el) el.hidden = hide;
            }
            loginCard.querySelectorAll('input[name="auth_view"]').forEach(el => el.value = view);
            if (title) title.textContent = view === 'register' ? '注册索克派' : '登录索克派';
            if (focus) {
                panel.tabIndex = -1; panel.focus({preventScroll:true});
                const heading = title || loginCard;
                if (loginCard.getBoundingClientRect().top < 0) heading.scrollIntoView({block:'start'});
            }
            return true;
        }
        loginCard.addEventListener('click', event => {
            const link = event.target.closest('[data-auth-show]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            if (show(link.dataset.authShow, true)) { event.preventDefault(); history.replaceState(null, '', link.href); }
        });
        show(loginCard.dataset.authView);
        window.addEventListener('popstate', () => show(new URL(location.href).searchParams.get('auth_view') || 'phone'));
    }

    const email = document.getElementById('account_email');
    if (email) {
        email.readOnly = true;
        email.required = false;
        email.removeAttribute('aria-required');
        if (document.getElementById('sscn-account-email-help')) email.setAttribute('aria-describedby', 'sscn-account-email-help');
        if (!email.value) email.placeholder = '尚未添加邮箱';
        document.querySelector('label[for="account_email"] .required')?.remove();
    }
    const dialog = document.querySelector('.sscn-reauth-dialog');
    if (dialog && typeof dialog.showModal === 'function') {
        dialog.removeAttribute('open');
        dialog.showModal();
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            const cancel = dialog.querySelector('[data-binding-cancel]');
            if (cancel && !cancel.disabled) cancel.form.requestSubmit();
        });
    } else {
        document.querySelector('.sscn-binding-editor')?.focus();
    }
    document.querySelectorAll('[data-auth-resend]').forEach(button => {
        const deadline = Date.now() + Number(button.dataset.authResend) * 1000;
        const update = () => {
            const left = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
            button.disabled = left > 0;
            button.textContent = left ? `${left} 秒后可重新发送` : '重新发送验证码';
            if (left) window.setTimeout(update, 500);
        };
        update();
    });
    document.querySelectorAll('.sscn-auth-form').forEach(form => {
        form.addEventListener('submit', () => {
            form.querySelectorAll('button[type="submit"], button:not([type])').forEach(button => {
                button.disabled = true; button.textContent = '正在处理…';
            });
        });
    });
    window.addEventListener('pageshow', event => { if (event.persisted) window.location.reload(); });
}());
