/* Prototype strictly client-side. No fetch, storage, cookies or real authentication. */
(() => {
    'use strict';
    const dialog = document.getElementById('authDialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const login = document.getElementById('demoLogin');
    const result = document.getElementById('auth-result');
    const byId = (id) => document.getElementById(id);
    let returnFocus = null;

    const setResult = (message) => {
        result.textContent = message;
        result.dataset.state = 'success';
        result.hidden = false;
    };
    const clearResult = () => {
        result.hidden = true;
        result.textContent = '';
    };
    const resetPasswordToggles = () => {
        dialog.querySelectorAll('[data-password-target]').forEach(button => {
            const input = byId(button.dataset.passwordTarget);
            input.type = 'password';
            button.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-label', 'Afficher le mot de passe');
            button.querySelector('i').className = 'bi bi-eye';
        });
    };
    const openDialog = (trigger) => {
        if (!dialog.open) returnFocus = trigger;
        clearResult();
        resetPasswordToggles();
        const mobileMenu = byId('mainNav');
        if (mobileMenu && mobileMenu.classList.contains('show') && window.bootstrap) {
            window.bootstrap.Collapse.getOrCreateInstance(mobileMenu, {toggle:false}).hide();
        }
        if (!dialog.open) dialog.showModal();
        document.body.classList.add('auth-dialog-open');
        byId('demo-login-email').focus({preventScroll:true});
    };

    document.querySelectorAll('[data-auth-open]').forEach(button => {
        button.addEventListener('click', () => openDialog(button));
    });
    dialog.querySelector('[data-auth-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
        document.body.classList.remove('auth-dialog-open');
        login.reset();
        resetPasswordToggles();
        clearResult();
        if (returnFocus && returnFocus.getClientRects().length) returnFocus.focus({preventScroll:true});
        else byId('siteNav')?.querySelector('.navbar-toggler')?.focus();
    });
    dialog.querySelectorAll('[data-password-target]').forEach(button => {
        button.addEventListener('click', () => {
            const input = byId(button.dataset.passwordTarget);
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(reveal));
            button.setAttribute('aria-label', reveal ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
            button.querySelector('i').className = reveal ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });
    login.addEventListener('input', clearResult);
    login.addEventListener('submit', event => {
        event.preventDefault();
        if (!login.reportValidity()) return;
        setResult('Formulaire de connexion valide (simulation). Aucun compte n’a été authentifié.');
        byId('demo-login-password').value = '';
        resetPasswordToggles();
    });
})();
