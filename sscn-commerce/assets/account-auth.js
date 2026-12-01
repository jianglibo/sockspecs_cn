(function () {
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
