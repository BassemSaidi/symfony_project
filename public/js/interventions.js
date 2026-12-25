(() => {
    const one = selector => document.querySelector(selector);
    const all = selector => [...document.querySelectorAll(selector)];
    const search = one('#job-search');
    setTimeout(()=>one('.toast')?.remove(),8000);
    if (search) {
        const results=one('#job-results');
        let timer, pending;
        one('#expand').onclick=function(){
            const open=this.getAttribute('aria-expanded')==='true';
            this.setAttribute('aria-expanded',!open);
            this.textContent=open?'Tous les indicateurs':'Réduire';
            all('[data-extra]').forEach(card=>card.hidden=open);
        };
        function view(value) {
            results.dataset.mode=value;
            all('[data-view]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.view===value));
        }
        let initial=matchMedia('(max-width:740px)').matches?'cartes':'tableau';
        try {initial=localStorage.getItem('intervenio.jobs') || initial;} catch {}
        view(initial);
        all('[data-view]').forEach(b=>b.onclick=()=>{
            view(b.dataset.view);
            try {localStorage.setItem('intervenio.jobs',b.dataset.view);} catch {}
        });
        search.onsubmit=async event=>{
            event.preventDefault();
            clearTimeout(timer);
            pending?.abort();
            const controller=pending=new AbortController();
            const url=new URL(search.action);
            for (const [key,value] of new FormData(search)) if (value) url.searchParams.set(key,value);
            results.setAttribute('aria-busy','true');
            try {
                const response=await fetch(url,{signal:controller.signal,headers:{'X-Requested-With':'XMLHttpRequest'}});
                if (response.redirected) return location.assign(response.url);
                if (!response.ok) throw Error();
                const html=await response.text();
                if (pending!==controller) return;
                results.innerHTML=html;
                history.replaceState(null,'',url);
                all('.tabs a').forEach(link=>{
                    const tab=new URL(link.href);
                    const status=tab.searchParams.get('statut') || '';
                    tab.search=url.search;
                    tab.searchParams.set('statut',status);
                    link.href=tab;
                });
            } catch (error) {
                if(error.name!=='AbortError') results.textContent='Recherche impossible. Vérifiez les filtres.';
            } finally {
                if(pending===controller) results.removeAttribute('aria-busy');
            }
        };
        search.elements.q.oninput=()=>{
            clearTimeout(timer);
            pending?.abort();
            timer=setTimeout(()=>search.requestSubmit(),300);
        };
        search.onchange=e=>{if(e.target!==search.elements.q)search.requestSubmit();};
        let dragged;
        results.ondragstart=e=>{dragged=e.target.closest('[data-target]');};
        results.ondragend=()=>dragged=null;
        results.ondragover=e=>{if(dragged && e.target.closest('[data-lane=planifiee]'))e.preventDefault();};
        results.ondrop=e=>{
            e.preventDefault();
            if(dragged && e.target.closest('[data-lane=planifiee]')) location.assign(dragged.dataset.target);
        };
    }

    all('.mutation').forEach(form=>form.onsubmit=e=>{
        if(form.dataset.busy || !confirm('Confirmer cette modification de l’intervention ?')) return e.preventDefault();
        form.dataset.busy='yes';
        form.querySelector('button').disabled=true;
    });
    all('[data-preview] img').forEach(image=>{
        function dimensions(){
            const label=document.createElement('small');
            label.textContent=image.naturalWidth+' × '+image.naturalHeight+' px';
            image.parentElement.parentElement.append(label);
        }
        if(image.naturalWidth) dimensions();
        else image.addEventListener('load',dimensions,{once:true});
    });
    all('[data-preview]').forEach(link=>link.onclick=e=>{
        e.preventDefault();
        one('#photo img').src=link.href;
        one('#photo').showModal();
        one('#photo button').onclick=()=>one('#photo').close();
    });
    if(location.pathname.endsWith('/historique')) one('#history')?.scrollIntoView();
    const form=one('#assignment');
    if(!form) return;
    const fields=form.elements;
    const selected=()=>one('[name=technician]:checked');
    const panels=all('[data-step-panel]');
    let step=Number(form.dataset.step), ready=false, pending, timer;
    const candidates=all('.candidate');
    const skills=new Set(candidates.flatMap(el=>Object.values(JSON.parse(el.dataset.skills))));
    skills.forEach(name=>one('#skill').add(new Option(name,name)));
    function filter(){
        candidates.forEach(el=>{
            const input=el.querySelector('input');
            el.hidden=!input.dataset.label.toLowerCase().includes(one('#find-tech').value.trim().toLowerCase())
                || (one('#skill').value && !Object.values(JSON.parse(el.dataset.skills)).includes(one('#skill').value))
                || (one('#load').value!=='' && +el.dataset.load>+one('#load').value)
                || (one('#free').value && Number(one('#free').value)===Number(input.disabled));
            if(el.hidden) input.checked=false;
        });
        one('#none').hidden=candidates.some(el=>!el.hidden);
        controls();
    }
    all('#find-tech,#skill,#load,#free').forEach(input=>input.oninput=filter);
    let lookup;
    all('[data-suggest]').forEach(button=>button.onclick=async event=>{
        event.preventDefault();
        lookup?.abort();
        lookup=new AbortController();
        const target=one('#suggestions');
        target.textContent='Recherche de créneaux libres…';
        try {
            const response=await fetch(form.dataset.check,{method:'POST',signal:lookup.signal,body:new URLSearchParams({
                id:form.dataset.id,_token:form.dataset.token,technician:button.dataset.suggest,
                start:one('#probe-start').value,end:one('#probe-end').value
            })});
            if (!response.ok) throw Error();
            const result=await response.json();
            target.textContent=result.message;
            for(const [start,end] of result.alternatives){
                const slot=document.createElement('button');
                slot.type='button';
                slot.className='secondary';
                slot.textContent=start.replace('T',' ')+' → '+end.replace('T',' ');
                slot.onclick=()=>{one('#probe-start').value=start;one('#probe-end').value=end;probe();};
                target.append(slot);
            }
            target.scrollIntoView({block:'nearest'});
        } catch(error) {
            if(error.name!=='AbortError') target.textContent='Vérification impossible. Actualisez la page.';
        }
    });
    function probe(){
        const url=new URL(location.href);
        for(const name of ['start','end']) url.searchParams.set(name,one('#probe-'+name).value);
        location.assign(url);
    }
    one('#probe').onclick=probe;
    all('#probe-start,#probe-end').forEach(el=>el.onchange=()=>{
        clearTimeout(timer);
        one('#next').disabled=true;
        timer=setTimeout(probe,800);
    });
    function controls(){
        one('#back').hidden=step===1;
        one('#next').hidden=step===4;
        one('#save').hidden=step!==4;
        one('#next').disabled=(step===2 && !selected()) || (step===3 && !ready);
        one('#save').disabled=!ready || !fields.namedItem('confirm').checked;
    }
    async function check(){
        pending?.abort();
        ready=false;
        controls();
        const controller=pending=new AbortController();
        const start=fields.start.value,end=fields.end.value;
        const minutes=(Date.parse(end+'Z')-Date.parse(start+'Z'))/60000;
        one('#duration').textContent=minutes>0?'Durée estimée · '+Math.floor(minutes/60)+' h '+(minutes%60)+' min':'Intervalle invalide';
        one('#availability').textContent='Vérification du planning…';
        one('#alternatives').replaceChildren();
        try {
            const response=await fetch(form.dataset.check,{method:'POST',signal:controller.signal,body:new URLSearchParams({
                id:form.dataset.id,_token:form.dataset.token,technician:selected().value,start,end
            })});
            if(!response.ok) throw Error();
            const result=await response.json();
            if(pending!==controller)return;
            ready=result.available;
            const output=one('#availability');
            output.className=ready?'ok':'problem';
            output.textContent=result.message;
            for (const [a,b] of result.alternatives) {
                const button=document.createElement('button');
                button.type='button';
                button.className='secondary';
                button.textContent=a.replace('T',' ')+' → '+b.replace('T',' ');
                button.onclick=()=>{fields.start.value=a;fields.end.value=b;check();};
                one('#alternatives').append(button);
            }
        } catch(e) {
            if(e.name!=='AbortError')one('#availability').textContent='Vérification impossible. Réessayez.';
        }
        controls();
    }
    function show(){
        panels.forEach((panel,i)=>panel.hidden=i!==step-1);
        all('.steps span').forEach((el,i)=>el.classList.toggle('selected',i<step));
        fields.namedItem('confirm').checked=false;
        if(step===3){
            all('.selection').forEach(el=>el.textContent=selected().dataset.label);
            check();
        }
        if(step===4)one('#summary').textContent=[fields.start.value.replace('T',' ')+' → '+fields.end.value.replace('T',' '),one('#duration').textContent,fields.note.value].join('\n');
        controls();
        const heading=panels[step-1].querySelector('h2');
        heading.tabIndex=-1;
        heading.focus({preventScroll:true});
    }
    all('[name=technician]').forEach(input=>input.onchange=()=>{ready=false;controls();});
    fields.start.oninput=fields.end.oninput=check;
    fields.namedItem('confirm').onchange=controls;
    one('#next').onclick=()=>{step++;show();};
    one('#back').onclick=()=>{step--;show();};
    form.onsubmit=e=>{
        if(step!==4 || !ready || form.dataset.busy) return e.preventDefault();
        form.dataset.busy='yes';
        one('#save').disabled=true;
    };
    show();
})();
