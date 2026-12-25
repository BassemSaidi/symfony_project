(() => {
    'use strict';
    const root = document.querySelector('#planning-calendar');
    if (!root) return;
    const one = (selector, scope = root) => scope.querySelector(selector);
    const all = (selector, scope = root) => [...scope.querySelectorAll(selector)];
    const grid = one('[data-calendar-grid]');
    const dateInput = one('[data-calendar-date]');
    const loading = one('[data-calendar-loading]');
    const errorBox = one('[data-calendar-error]');
    const title = one('[data-calendar-title]');
    const dayFormatter = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Africa/Tunis', year: 'numeric', month: '2-digit', day: '2-digit'
    });
    const timeFormatter = new Intl.DateTimeFormat('fr-TN', {
        timeZone: 'Africa/Tunis', hour: '2-digit', minute: '2-digit', hour12: false
    });
    const longFormatter = new Intl.DateTimeFormat('fr-TN', {
        timeZone: 'Africa/Tunis', dateStyle: 'full', timeStyle: 'short'
    });
    const monthFormatter = new Intl.DateTimeFormat('fr-TN', {
        timeZone: 'Africa/Tunis', month: 'long', year: 'numeric'
    });
    let activeView = 'month';
    let selectedDay = parseDay(dateInput.value || root.dataset.defaultDate);
    let events = [];
    let currentFetch;
    let requestId = 0;

    function parseDay(value) {
        const [year, month, day] = value.split('-').map(Number);
        return new Date(Date.UTC(year, month - 1, day, 12));
    }
    function dayKey(date) {
        return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}-${String(date.getUTCDate()).padStart(2, '0')}`;
    }
    function addDays(date, amount) {
        const next = new Date(date);
        next.setUTCDate(next.getUTCDate() + amount);
        return next;
    }
    function getTunisDay(value) {
        const parts = Object.fromEntries(dayFormatter.formatToParts(new Date(value)).map(part => [part.type, part.value]));
        return `${parts.year}-${parts.month}-${parts.day}`;
    }
    function getTunisTime(value) {
        return timeFormatter.format(new Date(value));
    }
    function period() {
        if (activeView === 'day') return {start: selectedDay, end: addDays(selectedDay, 1)};
        if (activeView === 'week' || activeView === 'list') {
            const monday = addDays(selectedDay, -((selectedDay.getUTCDay() + 6) % 7));
            return {start: monday, end: addDays(monday, 7)};
        }
        const first = new Date(Date.UTC(selectedDay.getUTCFullYear(), selectedDay.getUTCMonth(), 1, 12));
        const monday = addDays(first, -((first.getUTCDay() + 6) % 7));
        return {start: monday, end: addDays(monday, 42)};
    }
    function statusLabel(event) {
        const labels = {
            en_attente: 'En attente', planifiee: 'Planifiée', acceptee:'Acceptée', affectee: 'Affectée',
            en_cours: 'En cours', terminee: 'Terminée', cloturee: 'Clôturée',
            annulee: 'Annulée', refusee: 'Refusée', active: 'Active', annulee_absence: 'Annulée'
        };
        return labels[event.extendedProps.status] || String(event.extendedProps.status || '').replace(/_/g, ' ') || '—';
    }
    function eventTime(event) {
        return event.start ? getTunisTime(event.start) : '';
    }
    function eventDayEnd(event) {
        if (!event.end) return getTunisDay(event.start);
        const end = new Date(event.end);
        const sameMinute = getTunisTime(end)==='00:00' && end.getSeconds()===0;
        const endKey = getTunisDay(event.end);
        return sameMinute && endKey > getTunisDay(event.start) ? dayKey(addDays(parseDay(endKey), -1)) : endKey;
    }
    function safeText(value) {
        return document.createTextNode(String(value ?? ''));
    }
    function absenceUrl(key) {
        const url = new URL(root.dataset.absenceUrl || '/admin/disponibilites', document.baseURI);
        url.searchParams.set('date', key);
        const technician = one('[data-calendar-filter="technicien"]').value;
        if (technician) url.searchParams.set('technicien', technician);
        return url.href;
    }
    function showEvent(event) {
        const dialog = document.querySelector('[data-event-dialog]');
        if (!dialog) return;
        one('[data-event-title]', dialog).textContent = event.title;
        one('[data-event-kind]', dialog).textContent = event.extendedProps.kind === 'intervention' ? 'Intervention' : 'Indisponibilité';
        one('[data-event-technician]', dialog).textContent = event.extendedProps.technician || '—';
        one('[data-event-status]', dialog).textContent = event.extendedProps.category
            ? `${event.extendedProps.category} · ${event.extendedProps.priority} · ${statusLabel(event)}`
            : statusLabel(event);
        one('[data-event-start]', dialog).textContent = event.start ? longFormatter.format(new Date(event.start)) : 'Non renseigné';
        one('[data-event-end]', dialog).textContent = event.end ? longFormatter.format(new Date(event.end)) : 'Fin non planifiée';
        const details = one('[data-work-details]',dialog);
        details.hidden = !event.extendedProps.detailUrl;
        if (!details.hidden) details.href=event.extendedProps.detailUrl;
        const edit = one('[data-event-edit]', dialog);
        edit.textContent=details.hidden?'Modifier l’indisponibilité':'Modifier le créneau';
        if (event.extendedProps.editUrl) {
            edit.href = event.extendedProps.editUrl;
            edit.hidden = false;
        } else {
            edit.hidden = true;
            edit.removeAttribute('href');
        }
        dialog.showModal();
    }
    function makeEventButton(event) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'calendar-event';
        button.style.setProperty('--event-color', event.color || '#176de0');
        button.title = `${event.title} · ${event.extendedProps.technician || ''}`;
        if (eventTime(event)) {
            const time = document.createElement('span');
            time.className = 'calendar-event-time';
            time.textContent = eventTime(event);
            button.append(time);
        }
        if (event.extendedProps.kind==='intervention' && event.extendedProps.editUrl && event.end) {
            button.draggable=true;
            button.addEventListener('dragstart', e => e.dataTransfer.setData('application/x-intervenio',event.id));
            const handle=document.createElement('span');
            handle.textContent='↔';
            handle.draggable=true;
            handle.title='Faire glisser pour modifier le jour de fin';
            handle.addEventListener('dragstart',e=>{
                e.stopPropagation();
                e.dataTransfer.setData('application/x-resize',event.id);
            });
            button.append(handle);
        }
        button.append(safeText(event.title));
        button.addEventListener('click', () => showEvent(event));
        return button;
    }
    function eventsForDay(key) {
        return events.filter(event => {
            const first = getTunisDay(event.start);
            const last = eventDayEnd(event);
            return first <= key && last >= key;
        }).sort((a, b) => String(a.start).localeCompare(String(b.start)));
    }
    function setTitle(range) {
        if (activeView === 'day') {
            title.textContent = new Intl.DateTimeFormat('fr-TN', {timeZone: 'Africa/Tunis', dateStyle: 'full'}).format(range.start);
        } else if (activeView === 'week' || activeView === 'list') {
            const last = addDays(range.end, -1);
            title.textContent = range.start.getUTCMonth() === last.getUTCMonth()
                ? `${range.start.getUTCDate()}–${last.getUTCDate()} ${monthFormatter.format(range.start)}`
                : `${new Intl.DateTimeFormat('fr-TN', {timeZone:'Africa/Tunis',day:'numeric',month:'short'}).format(range.start)} – ${new Intl.DateTimeFormat('fr-TN', {timeZone:'Africa/Tunis',day:'numeric',month:'short',year:'numeric'}).format(last)}`;
        } else {
            title.textContent = monthFormatter.format(selectedDay);
        }
    }
    function renderCalendar() {
        const range = period();
        setTitle(range);
        grid.replaceChildren();
        grid.className = `calendar-grid ${activeView}-view`;
        if (activeView === 'list') {
            for (let date = range.start; date < range.end; date = addDays(date, 1)) {
                const key = dayKey(date);
                const row = document.createElement('div');
                row.className = 'calendar-list-day';
                const heading = document.createElement('strong');
                heading.textContent = new Intl.DateTimeFormat('fr-TN', {timeZone:'Africa/Tunis',dateStyle:'full'}).format(date);
                const items = document.createElement('div');
                items.className = 'calendar-list-items';
                eventsForDay(key).forEach(event => items.append(makeEventButton(event)));
                const add = document.createElement('a');
                add.className = 'calendar-add-absence';
                add.href = absenceUrl(key);
                add.textContent = 'Déclarer une indisponibilité';
                row.append(heading, add, items);
                if (!items.childElementCount) {
                    const empty = document.createElement('span');
                    empty.className = 'muted-cell';
                    empty.textContent = 'Aucun événement';
                    items.append(empty);
                }
                grid.append(row);
            }
            return;
        }
        if (activeView === 'month' || activeView === 'week') {
            const weekdays = activeView === 'month'
                ? ['Lun.', 'Mar.', 'Mer.', 'Jeu.', 'Ven.', 'Sam.', 'Dim.']
                : Array.from({length: 7}, (_, index) => new Intl.DateTimeFormat('fr-TN', {
                    timeZone: 'Africa/Tunis', weekday: 'short'
                }).format(addDays(range.start, index)));
            weekdays.forEach(label => {
                const weekday = document.createElement('div');
                weekday.className = 'calendar-weekday';
                weekday.textContent = label;
                grid.append(weekday);
            });
        }
        const days = activeView === 'day' ? [selectedDay] : Array.from({length: activeView === 'week' ? 7 : 42}, (_, index) => addDays(range.start, index));
        const today = root.dataset.defaultDate;
        days.forEach(date => {
            const key = dayKey(date);
            const cell = document.createElement('section');
            cell.className = 'calendar-day';
            if (activeView === 'month' && date.getUTCMonth() !== selectedDay.getUTCMonth()) cell.classList.add('outside-month');
            if (key === today) cell.classList.add('today');
            const head = document.createElement('div');
            head.className = 'calendar-day-head';
            const number = document.createElement('span');
            number.className = 'calendar-day-number';
            number.textContent = String(date.getUTCDate());
            const add = document.createElement('a');
            add.className = 'calendar-add-absence';
            add.href = absenceUrl(key);
            add.setAttribute('aria-label', `Déclarer une indisponibilité le ${key}`);
            add.innerHTML = '<i class="bi bi-plus"></i>';
            const schedule=document.createElement('button');
            schedule.type='button';
            schedule.title='Planifier une intervention le '+key;
            schedule.innerHTML='<i class="bi bi-calendar-plus"></i>';
            schedule.onclick=()=>plan(key);
            cell.ondragover=e=>e.preventDefault();
            cell.ondrop=e=>{
                e.preventDefault();
                const resize=e.dataTransfer.getData('application/x-resize');
                const id=resize || e.dataTransfer.getData('application/x-intervenio');
                const item=events.find(event=>event.id===id);
                if (!item?.extendedProps.editUrl || item.extendedProps.kind!=='intervention' || !item.end) return;
                const url=new URL(item.extendedProps.editUrl,document.baseURI);
                const days=(parseDay(key)-parseDay(resize?eventDayEnd(item):getTunisDay(item.start)))/86400000;
                const shift=(value,n)=>dayKey(addDays(parseDay(getTunisDay(value)),n))+'T'+getTunisTime(value);
                url.searchParams.set('start',shift(item.start,resize?0:days));
                url.searchParams.set('end',shift(item.end,days));
                if (confirm('Vérifier cette proposition de créneau ? La réservation actuelle reste en place jusqu’à la confirmation finale.')) location.assign(url);
            };
            head.append(number, schedule, add);
            cell.append(head);
            const dayEvents = eventsForDay(key);
            const visible = dayEvents.slice(0, activeView === 'month' ? 3 : 12);
            visible.forEach(event => cell.append(makeEventButton(event)));
            if (dayEvents.length > visible.length) {
                const more = document.createElement('span');
                more.className = 'calendar-more';
                more.textContent = `+${dayEvents.length - visible.length} autres`;
                cell.append(more);
            }
            grid.append(cell);
        });
    }
    async function loadEvents() {
        const thisRequest = ++requestId;
        currentFetch?.abort();
        currentFetch = new AbortController();
        errorBox.hidden = true;
        loading.setAttribute('aria-busy', 'true');
        const range = period();
        const url = new URL(root.dataset.eventsUrl, document.baseURI);
        url.searchParams.set('start', dayKey(range.start));
        url.searchParams.set('end', dayKey(range.end));
        all('[data-calendar-filter]').forEach(control => {
            if (control.value) url.searchParams.set(control.dataset.calendarFilter, control.value);
        });
        try {
            const response = await fetch(url, {signal: currentFetch.signal, headers: {'Accept':'application/json'}});
            if (!response.ok) throw new Error('Le planning ne peut pas être chargé. Actualisez la page.');
            const payload = await response.json();
            if (!Array.isArray(payload)) throw new Error('La réponse du planning est invalide.');
            if (thisRequest !== requestId) return;
            events = payload;
            renderCalendar();
        } catch (error) {
            if (error.name !== 'AbortError' && thisRequest === requestId) {
                errorBox.textContent = error.message || 'Erreur de chargement du planning.';
                errorBox.hidden = false;
                grid.replaceChildren();
            }
        } finally {
            if (thisRequest === requestId) loading.removeAttribute('aria-busy');
        }
    }
    function plan(key) {
        const select=one('[data-plan-request]');
        if (!select.value) {
            select.focus();
            select.setCustomValidity('Choisissez d’abord une demande à planifier.');
            select.reportValidity();
            select.onchange=()=>select.setCustomValidity('');
            return;
        }
        const url=new URL(select.value,document.baseURI);
        url.searchParams.set('start',key+'T09:00');
        url.searchParams.set('end',key+'T10:00');
        location.assign(url);
    }
    one('[data-plan-open]').onclick=()=>plan(dayKey(selectedDay));
    window.addEventListener('pageshow',event=>{ if(event.persisted) loadEvents(); });
    function move(amount) {
        if (activeView === 'month') selectedDay = new Date(Date.UTC(selectedDay.getUTCFullYear(), selectedDay.getUTCMonth() + amount, 1, 12));
        else selectedDay = addDays(selectedDay, amount * (activeView === 'day' ? 1 : 7));
        dateInput.value = dayKey(selectedDay);
        loadEvents();
    }
    all('[data-calendar-step]').forEach(button => button.addEventListener('click', () => move(Number(button.dataset.calendarStep))));
    one('[data-calendar-today]').addEventListener('click', () => {
        selectedDay = parseDay(root.dataset.defaultDate);
        dateInput.value = dayKey(selectedDay);
        loadEvents();
    });
    all('[data-calendar-view]').forEach(button => button.addEventListener('click', () => {
        activeView = button.dataset.calendarView;
        all('[data-calendar-view]').forEach(view => view.setAttribute('aria-pressed', String(view === button)));
        loadEvents();
    }));
    dateInput.addEventListener('change', () => {
        if (/^\d{4}-\d{2}-\d{2}$/.test(dateInput.value)) {
            selectedDay = parseDay(dateInput.value);
            loadEvents();
        }
    });
    all('[data-calendar-filter]').forEach(control => control.addEventListener('change', loadEvents));
    const dialog = document.querySelector('[data-event-dialog]');
    dialog?.querySelectorAll('[data-dialog-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog?.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    loadEvents();
})();
