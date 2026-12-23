(() => {
    const root = document.documentElement;
    const one = selector => document.querySelector(selector);
    const all = selector => document.querySelectorAll(selector);
    const mobile = matchMedia('(max-width: 980px)');
    function preference(key, value) {
        try {
            if (value === undefined) return localStorage.getItem('intervenio.' + key);
            localStorage.setItem('intervenio.' + key, value);
        } catch { /* Le tableau reste utilisable sans stockage. */ }
    }

    function theme(dark) {
        root.classList.toggle('dark', dark);
        one('#theme i').className = dark ? 'bi bi-sun' : 'bi bi-moon';
        one('#theme').title = dark ? 'Mode clair' : 'Mode sombre';
        window.dispatchEvent(new Event('dashboard-theme'));
    }
    theme(preference('theme') === 'dark');
    one('#theme').onclick = () => {
        const dark = !root.classList.contains('dark');
        theme(dark);
        preference('theme', dark ? 'dark' : 'light');
    };

    function menu(open) {
        root.classList.toggle('menu', open);
        one('#sidebar').inert = !open;
        one('.workspace').inert = mobile.matches && open;
        one('header [data-toggle]').setAttribute('aria-expanded', open);
    }
    function restore() {
        menu(!mobile.matches && preference('sidebar') !== 'closed');
    }
    restore();
    mobile.addEventListener('change', restore);
    all('[data-toggle]').forEach(button => button.onclick = () => {
        const open = !root.classList.contains('menu');
        menu(open);
        if (!mobile.matches) preference('sidebar', open ? 'open' : 'closed');
        else one(open ? 'aside button' : 'header button').focus();
    });
    const profile = one('.profile');
    document.addEventListener('click', e => {
        if (!profile.contains(e.target)) profile.open = false;
        if (mobile.matches && e.target.closest('aside a')) menu(false);
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            profile.open = false;
            if (mobile.matches) menu(false);
        }
    });
    one('#reload').onclick = () => location.reload();
    if (!one('#charts')) return;
    const home = one('nav a');
    const title = one('.crumb strong');
    function highlight() {
        const current = [...all('nav a')].find(a => a.hash && a.hash === location.hash) || home;
        all('nav a').forEach(a => a.removeAttribute('aria-current'));
        current.setAttribute('aria-current', 'page');
        title.textContent = current.textContent;
    }
    highlight();
    window.addEventListener('hashchange', highlight);
    const date = one('time');
    date.textContent = new Date(date.dateTime + 'T12:00').toLocaleDateString('fr-FR', {dateStyle:'full'});

    one('#more').onclick = function () {
        const expanded = this.getAttribute('aria-expanded') !== 'true';
        this.setAttribute('aria-expanded', expanded);
        all('.metric:nth-child(n+5)').forEach(card => card.hidden = !expanded);
        this.firstChild.textContent = expanded ? 'Réduire ' : 'Tous les indicateurs ';
    };
    one('#period').onchange = function () {
        this.form.action = location.pathname;
        this.form.requestSubmit();
    };

    const form = one('#interventions form');
    let timer;
    form.querySelector('input[type=search]').oninput = () => {
        clearTimeout(timer);
        timer = setTimeout(() => form.requestSubmit(), 350);
    };
    form.querySelectorAll('select').forEach(control => control.onchange = () => form.requestSubmit());
    let pending;
    form.onsubmit = async event => {
        event.preventDefault();
        clearTimeout(timer);
        pending?.abort();
        pending = new AbortController();
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form));
        try {
            const response = await fetch(url, {signal:pending.signal});
            if (!response.ok || response.redirected) throw Error();
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const section = one('#interventions');
            const result = doc.querySelector('#interventions');
            section.querySelector('h2').textContent = result.querySelector('h2').textContent;
            while (section.children.length > 1) section.lastElementChild.remove();
            section.append(...Array.from(result.children).slice(1));
            history.replaceState(null, '', url);
            highlight();
            one('.search input[name=q]').value = form.elements.q.value;
            for (const key of ['q','status','sort']) {
                one('#period').form.elements[key].value = form.elements[key].value;
            }
        } catch (error) {
            if (error.name !== 'AbortError') location.assign(url);
        }
    };
})();
