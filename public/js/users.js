(() => {
    const form = document.querySelector('#directory-filter');
    const fields = form.elements;
    const results = document.querySelector('#results');
    const modal = document.querySelector('#account-dialog');
    const feedback = document.querySelector('#feedback');
    const headers = {'X-Requested-With':'XMLHttpRequest'};
    let debounce, pending, loading, hide;

    function toast(message) {
        clearTimeout(hide);
        feedback.textContent = message;
        hide = setTimeout(() => feedback.replaceChildren(), 5000);
    }
    if (feedback.textContent.trim()) toast(feedback.textContent);
    function sync() {
        const custom = fields.period.value === 'custom';
        document.querySelector('#dates').hidden = !custom;
        fields.from.required = fields.to.required = custom;
        fields.from.disabled = fields.to.disabled = !custom;
        fields.to.min = fields.from.value;
        document.querySelectorAll('.tabs a').forEach((tab,i) => {
            tab.classList.toggle('chosen', (fields.status.value === 'archived') === Boolean(i));
        });
    }
    function menus() {
        results.querySelectorAll('.dots').forEach(button => new bootstrap.Dropdown(button, {
            popperConfig: config => ({...config,strategy:'fixed'})
        }));
    }
    sync();
    menus();
    async function list(url) {
        clearTimeout(debounce);
        pending?.abort();
        const controller = pending = new AbortController();
        results.setAttribute('aria-busy','true');
        try {
            const response = await fetch(url,{headers,signal:controller.signal});
            if (response.redirected) return location.assign(response.url);
            if (!response.ok) throw Error();
            const html = await response.text();
            if (controller !== pending) return;
            results.querySelectorAll('.dots').forEach(b => bootstrap.Dropdown.getInstance(b)?.dispose());
            results.innerHTML = html;
            menus();
            history.replaceState(null,'',url);
            fields.sort.value = url.searchParams.get('sort') || 'created';
            fields.dir.value = url.searchParams.get('dir') || 'desc';
            for (const key of ['q','role','department','period','status','from','to']) {
                if (!fields[key]) continue;
                const next = url.searchParams.get(key) || '';
                if (fields[key].value !== next) fields[key].value = next;
            }
            sync();
        } catch (e) {
            if (e.name !== 'AbortError') toast('Chargement impossible. Vérifiez les filtres et réessayez.');
        } finally {
            if (pending === controller) results.removeAttribute('aria-busy');
        }
    }
    form.onsubmit = e => {
        e.preventDefault();
        const url = new URL(form.action);
        url.search = new URLSearchParams(new FormData(form));
        const page = fields.role?.selectedOptions[0]?.dataset.page;
        if (page) {
            url.pathname = page;
            url.searchParams.delete('role');
            location.assign(url);
            return;
        }
        list(url);
    };
    form.onchange = e => {
        if (e.target === fields.q) return;
        sync();
        if (form.checkValidity()) form.requestSubmit();
    };
    fields.q.oninput = () => {
        pending?.abort();
        clearTimeout(debounce);
        debounce = setTimeout(()=>form.requestSubmit(),300);
    };
    document.querySelector('#clear-query').onclick = () => {
        fields.q.value = '';
        fields.q.focus();
        form.requestSubmit();
    };

    function display(html, action) {
        const content = new DOMParser().parseFromString(html,'text/html').querySelector('.account-sheet');
        if (!content) throw Error();
        modal.replaceChildren(content);
        if (!modal.open) modal.showModal();
        const panel = action ? document.getElementById(action) : null;
        if (panel) panel.open = true;
        const focus = panel?.querySelector('[data-close]') || modal.querySelector('[aria-invalid], .problem') || modal.querySelector('input:not([type=hidden]), [data-close]');
        if (focus) {
            if (focus.matches('.problem')) focus.tabIndex = -1;
            focus.focus();
        }
    }
    async function openAccount(link) {
        loading?.abort();
        loading = new AbortController();
        try {
            modal.innerHTML = '<div aria-busy="true" aria-label="Chargement"></div>';
            if (!modal.open) modal.showModal();
            const response = await fetch(link.href,{headers,signal:loading.signal});
            if (response.redirected) return location.assign(response.url);
            if (!response.ok) throw Error();
            display(await response.text(),link.dataset.account);
        } catch (e) {
            if (e.name !== 'AbortError') {
                modal.close();
                toast('Impossible de consulter ce compte.');
            }
        }
    }
    modal.onclose = () => loading?.abort();
    document.addEventListener('click', e => {
        if (e.ctrlKey || e.metaKey || e.shiftKey) return;
        const link = e.target.closest('a[data-list],a[data-account],a[data-close]');
        if (!link) return;
        e.preventDefault();
        if (link.hasAttribute('data-list')) list(new URL(link.href));
        else if (link.hasAttribute('data-close')) modal.close();
        else openAccount(link);
    });
    let saving = false;
    modal.oncancel = e => { if (saving) e.preventDefault(); };
    modal.onsubmit = async e => {
        e.preventDefault();
        if (saving) return;
        saving = true;
        const button = e.submitter || e.target.querySelector('button');
        button.disabled = true;
        try {
            const response = await fetch(e.target.action,{method:'POST',body:new FormData(e.target),headers});
            if (response.redirected) return location.assign(response.url);
            if (response.status === 204) return location.reload();
            if (response.status === 422) {
                display(await response.text());
                const message = document.createElement('div');
                message.className = 'save-error';
                message.setAttribute('role','alert');
                message.textContent = 'Enregistrement impossible. Vérifiez les informations indiquées.';
                modal.prepend(message);
                setTimeout(() => message.remove(),4000);
            }
            else throw Error();
        } catch {
            modal.close();
            toast('Échec de l’opération. Actualisez la page avant de réessayer.');
        } finally {
            saving = false;
            button.disabled = false;
        }
    };
})();
