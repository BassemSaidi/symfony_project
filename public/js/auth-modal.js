/* Fenêtre de connexion : ouverture, fermeture, affichage du mot de passe. Le formulaire est envoyé en POST à Symfony. */
(() => {
    'use strict';
    const dialog = document.getElementById('authDialog');
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const login = document.getElementById('loginForm');
    const result = document.getElementById('auth-result');
    const byId = (id) => document.getElementById(id);
    let returnFocus = null;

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
    const openDialog = (trigger, keepResult = false) => {
        if (!dialog.open) returnFocus = trigger;
        if (!keepResult) clearResult();
        resetPasswordToggles();
        const mobileMenu = byId('mainNav');
        if (mobileMenu && mobileMenu.classList.contains('show') && window.bootstrap) {
            window.bootstrap.Collapse.getOrCreateInstance(mobileMenu, {toggle:false}).hide();
        }
        if (!dialog.open) dialog.showModal();
        document.body.classList.add('auth-dialog-open');
        const email = byId('login-email');
        (email.value ? byId('login-password') : email).focus({preventScroll:true});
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

    // Page /connexion : la fenêtre s'ouvre seule et garde le message d'erreur du serveur.
    if ('authAutoopen' in dialog.dataset) openDialog(null, true);
})();
