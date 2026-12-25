(() => {
    const one = selector => document.querySelector(selector);
    const all = selector => document.querySelectorAll(selector);
    document.documentElement.classList.add('enhanced');
    setTimeout(() => one('.toast')?.remove(), 5000);
    const shortcuts = document.createElement('div');
    shortcuts.className = 'shortcuts';
    shortcuts.setAttribute('role','navigation');
    shortcuts.setAttribute('aria-label','Acc?s rapides');
    for (const link of all('#sidebar nav a')) {
        const icon = link.cloneNode(true);
        icon.replaceChildren(icon.querySelector('i'));
        shortcuts.append(icon);
    }
    document.body.append(shortcuts);

    const form = one('[data-guard]');
    if (form?.id === 'wizard') {
        form.addEventListener('keydown', event => {
            if (event.key === 'Enter' && event.target.matches('input:not([type=file],[type=search])')) {
                event.preventDefault();
                const submit = form.querySelector('button.primary');
                if (!submit.disabled) form.requestSubmit(submit);
            }
        });
    }
    if (form) {
        let changed = false;
        let sending = false;
        form.addEventListener('input', () => changed = true);
        window.addEventListener('beforeunload', event => {
            if (changed && !sending) {
                event.preventDefault();
                event.returnValue = true;
            }
        });
        form.addEventListener('submit',event => {
            if (sending || (event.submitter?.value === 'cancel' && !confirm('Abandonner cette demande et retirer les photos ?'))) {
                event.preventDefault();
                return;
            }
            sending = true;
            form.setAttribute('aria-disabled','true');
            if (event.submitter) event.submitter.textContent = 'Chargement…';
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted && sending) location.replace(location.href);
        });
    }
    const search = one('#category-search');
    if (search) {
        const normalize = text => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
        search.oninput = () => {
            for (const card of all('.choices label')) {
                card.hidden = !normalize(card.textContent).includes(normalize(search.value.trim()));
            }
            one('#no-match').hidden = !!one('.choices label:not([hidden])');
        };
        search.onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
    }
    const description = one('textarea');
    if (description) {
        const count = () => one('#counter').textContent = description.value.length + ' / 5 000';
        description.oninput = count;
        count();
        const input = one('.drop input');
        const drop = one('.drop');
        const previews = one('#previews');
        const error = one('#file-error');
        let photos = [];
        function render() {
            const data = new DataTransfer();
            previews.replaceChildren();
            photos.forEach((file,index) => {
                data.items.add(file);
                const card = document.createElement('div');
                const image = new Image();
                image.alt = 'Aperçu ' + (index+1);
                const loading = document.createElement('small');
                loading.textContent = 'Chargement…';
                const url = URL.createObjectURL(file);
                image.onload = image.onerror = () => {
                    URL.revokeObjectURL(url);
                    loading.remove();
                };
                image.src = url;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = 'Retirer';
                remove.onclick = () => {
                    photos.splice(index,1);
                    error.textContent = '';
                    render();
                };
                card.append(loading,image,remove);
                previews.append(card);
            });
            input.files = data.files;
        }
        function add(files) {
            error.textContent = '';
            for (const file of files) {
                if (photos.length + one('#existing').childElementCount >= 5) {
                    error.textContent = 'Cinq photos maximum.';
                    break;
                }
                if (!['image/png','image/jpeg','image/webp'].includes(file.type) || file.size > 5242880) {
                    error.textContent = 'Photo ignorée. Utilisez JPEG, PNG ou WebP, jusqu’à 5 Mo.';
                    continue;
                }
                photos.push(file);
            }
            render();
            input.dispatchEvent(new Event('input',{bubbles:true}));
        }
        if (typeof DataTransfer !== 'undefined') {
            input.onchange = () => add(input.files);
            drop.ondragover = event => {event.preventDefault();drop.classList.add('over');};
            drop.ondragleave = () => drop.classList.remove('over');
            drop.ondrop = event => {
                event.preventDefault();
                drop.classList.remove('over');
                add(event.dataTransfer.files);
            };
        }
    }
    const source = one('.sources');
    if (source) {
        const saved = JSON.parse(source.dataset.saved);
        const fields = form.elements;
        const keys = ['adresse','ville','code_postal'];
        const other = {};
        function switchAddress(first) {
            const useSaved = fields.source.value === 'saved';
            for (const key of keys) {
                const input = fields[key];
                if (!first && useSaved) other[key] = input.value;
                if (!first) input.value = useSaved ? saved[key] || '' : other[key] || '';
                input.readOnly = useSaved && !!saved[key];
            }
        }
        source.onchange = () => switchAddress(false);
        switchAddress(true);
    }

    const filters = one('#filters');
    if (!filters) return;
    const results = one('#results');
    function view(mode) {
        results.classList.toggle('tiles', mode === 'cards');
        all('[data-view]').forEach(b=>b.setAttribute('aria-pressed', String(b.dataset.view === mode)));
    }
    let mode = matchMedia('(max-width:740px)').matches ? 'cards' : 'table';
    try {mode = localStorage.getItem('intervenio.client.view') || mode;} catch {}
    view(mode);
    all('[data-view]').forEach(button => button.onclick = () => {
        view(button.dataset.view);
        try {localStorage.setItem('intervenio.client.view',button.dataset.view);} catch {}
    });
    let timer, pending;
    filters.onsubmit = async event => {
        event.preventDefault();
        clearTimeout(timer);
        pending?.abort();
        const controller = pending = new AbortController();
        results.setAttribute('aria-busy','true');
        const url = new URL(location.pathname,location.origin);
        url.search = new URLSearchParams(new FormData(filters));
        try {
            const response = await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'},signal:controller.signal});
            if (response.redirected) return location.assign(response.url);
            if (!response.ok) throw Error();
            const html = await response.text();
            if (controller !== pending) return;
            results.innerHTML = html;
            history.replaceState(null,'',url);
            all('.tabs a').forEach(link => {
                const tab = new URL(link.href);
                const state = tab.searchParams.get('status');
                tab.search = url.search;
                tab.searchParams.set('status',state);
                link.href = tab;
            });
        } catch (error) {
            if (error.name !== 'AbortError') results.textContent = 'Chargement impossible. Vérifiez les filtres et réessayez.';
        } finally {
            if (pending === controller) results.removeAttribute('aria-busy');
        }
    };
    filters.elements.q.oninput = () => {
        clearTimeout(timer);
        pending?.abort();
        timer=setTimeout(()=>filters.requestSubmit(),300);
    };
    filters.onchange = e => {
        if (e.target===filters.elements.q) return;
        filters.elements.to.min=filters.elements.from.value;
        filters.requestSubmit();
    };
})();
