(() => {
    'use strict';
    const root = document.documentElement;
    const one = (selector, scope = document) => scope.querySelector(selector);
    const all = (selector, scope = document) => [...scope.querySelectorAll(selector)];
    const readPreference = key => {
        try { return localStorage.getItem(`intervenio.${key}`); }
        catch { return null; }
    };
    const writePreference = (key, value) => {
        try { localStorage.setItem(`intervenio.${key}`, value); }
        catch { /* L’affichage reste utilisable sans stockage local. */ }
    };

    all('[data-dialog-open]').forEach(button => button.addEventListener('click', () => {
        const dialog = document.getElementById(button.dataset.dialogOpen);
        if (!dialog || typeof dialog.showModal !== 'function') return;
        dialog.showModal();
        one('input:not([type=hidden]),select,textarea,button', dialog)?.focus();
    }));
    all('dialog.module-dialog').forEach(dialog => {
        dialog.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });
        all('[data-dialog-close]', dialog).forEach(button => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => {
            document.querySelector(`[data-dialog-open="${CSS.escape(dialog.id)}"]`)?.focus();
        });
    });
    const reopen = one('dialog[data-reopen]');
    if (reopen && typeof reopen.showModal === 'function') reopen.showModal();

    document.addEventListener('submit', event => {
        const form = event.target.closest('form[data-confirm]');
        if (form && !window.confirm(form.dataset.confirm)) event.preventDefault();
    });
    all('form[data-auto-filter]').forEach(form => {
        let timer;
        const submit = () => {
            clearTimeout(timer);
            form.setAttribute('aria-busy', 'true');
            form.requestSubmit();
        };
        one('input[type=search]', form)?.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(submit, 350);
        });
        all('select', form).forEach(select => select.addEventListener('change', submit));
    });

    const viewButtons = all('[data-view]');
    if (viewButtons.length) {
        const modeKey = 'technicians.view';
        const views = all('[data-results-view]');
        const applyView = mode => {
            const selected = mode === 'cards' ? 'cards' : 'table';
            views.forEach(view => { view.hidden = view.dataset.resultsView !== selected; });
            viewButtons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.view === selected)));
            writePreference(modeKey, selected);
        };
        viewButtons.forEach(button => button.addEventListener('click', () => applyView(button.dataset.view)));
        applyView(readPreference(modeKey) || 'table');
    }

    all('.toast-message').forEach((toast, index) => {
        window.setTimeout(() => {
            toast.classList.add('toast-leaving');
            window.setTimeout(() => toast.remove(), 220);
        }, 4200 + index * 250);
    });
})();
