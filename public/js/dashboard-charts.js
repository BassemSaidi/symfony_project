(() => {
    const source = JSON.parse(document.querySelector('#charts').dataset.charts);
    const states = new Map(Object.entries(JSON.parse(document.querySelector('#charts').dataset.labels)));
    const colors = ['#3182f5','#1bb89b','#ffaf44','#9677ef','#eb657e','#36bbde','#71859e','#dd84cc'];
    const amount = new Intl.NumberFormat('fr-TN', {style:'currency',currency:'TND',currencyDisplay:'code'});
    function draw() {
        const style = getComputedStyle(document.documentElement);
        Chart.defaults.color = style.getPropertyValue('--muted').trim();
        Chart.defaults.font.family = '"Segoe UI", sans-serif';
        for (const [id, group] of Object.entries(source)) {
            const canvas = document.getElementById(id);
            if (!canvas) continue;
            Chart.getChart(canvas)?.destroy();
            const ring = id === 'states';
            const line = id === 'activity';
            const money = id === 'invoices';
            const labels = Object.keys(group).map(key => {
                if (ring) return states.get(key) ?? key.replaceAll('_',' ');
                if (id === 'categories') return key;
                const monthly = key.length === 7;
                return new Date(key + (monthly ? '-01' : '') + 'T12:00').toLocaleDateString('fr-FR',
                    monthly ? {month:'short',year:'2-digit'} : {day:'numeric',month:'short'});
            });
            const gradient = canvas.getContext('2d').createLinearGradient(0,0,0,240);
            gradient.addColorStop(0,'#3182f555');
            gradient.addColorStop(1,'#3182f502');
            new Chart(canvas, {
                type: ring ? 'doughnut' : line ? 'line' : 'bar',
                data: {labels, datasets:[{
                    data:Object.values(group).map(Number),
                    label:money ? 'Facturation TTC' : 'Interventions',
                    backgroundColor:line ? gradient : ring ? colors : money ? colors[1] : colors[0],
                    fill:line, borderColor:colors[0], borderWidth:line ? 3 : 0,
                    borderRadius:line ? 0 : 5, pointRadius:labels.length > 15 ? 1 : 3,
                    pointHoverRadius:5, cubicInterpolationMode:'monotone', maxBarThickness:45
                }]},
                options:{
                    responsive:true, maintainAspectRatio:false, locale:'fr-FR',
                    interaction:{intersect:ring,mode:ring ? 'nearest' : 'index'},
                    plugins:{
                        legend:{display:ring,position:'bottom',labels:{usePointStyle:true,boxHeight:8,padding:16}},
                        tooltip:{callbacks:{label:ctx => money ? amount.format(ctx.raw) : ctx.raw + ' intervention(s)'}}
                    },
                    scales:ring ? {} : {
                        x:{grid:{display:false},ticks:{maxRotation:25,maxTicksLimit:8,callback(value){
                            const label = this.getLabelForValue(value);
                            return label.length > 16 ? label.slice(0,15)+'…' : label;
                        }}},
                        y:{beginAtZero:true,grid:{color:style.getPropertyValue('--line').trim()},ticks:{precision:money ? 3 : 0,maxTicksLimit:6}}
                    }
                }
            });
        }
    }
    draw();
    window.addEventListener('dashboard-theme',draw);
})();
