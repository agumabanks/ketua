document.addEventListener('DOMContentLoaded', function () {
    const host = document.getElementById('chart-dashboard');
    const status = document.getElementById('chart-status');
    const retry = document.getElementById('chart-retry');
    const month = document.getElementById('months');
    const year = document.getElementById('years');
    let generation = 0;
    async function load() {
        const current = ++generation;
        status.textContent = 'Loading activity…'; retry.hidden = true;
        try {
            const body = new URLSearchParams({month:month.value,year:year.value});
            const response = await fetch(host.dataset.url, {method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:body,signal:AbortSignal.timeout(20000)});
            const payload = await response.json();
            if (!response.ok || !Array.isArray(payload.data)) throw new Error('Unavailable');
            if (current !== generation) return;
            const data = payload.data;
            const peak = Math.max(1,...data.flatMap(day => [Number(day.usersCount)||0,Number(day.postsCount)||0]));
            const ns = 'http://www.w3.org/2000/svg';
            const svg = document.createElementNS(ns,'svg'); svg.setAttribute('viewBox','0 0 700 230'); svg.setAttribute('role','img');
            const title = document.createElementNS(ns,'title'); title.textContent='Daily new users and posts for '+month.options[month.selectedIndex].text+' '+year.value; svg.appendChild(title);
            function node(name,attributes,text) { const item=document.createElementNS(ns,name); Object.entries(attributes).forEach(([key,value])=>item.setAttribute(key,String(value))); if(text!==undefined)item.textContent=text; svg.appendChild(item); return item; }
            for(let n=0;n<=4;n++){const y=15+n*45;node('line',{x1:38,y1:y,x2:690,y2:y,stroke:'#edf0f5'});node('text',{x:29,y:y+4,'text-anchor':'end',fill:'#9ba6b5','font-size':10},Math.round(peak*(1-n/4)));}
            const step = 650/Math.max(data.length,1);
            let users=0,posts=0;
            data.forEach((day,index)=>{
                const a=Math.max(0,Number(day.usersCount)||0),b=Math.max(0,Number(day.postsCount)||0);users+=a;posts+=b;
                [[a,'#e95c35',0],[b,'#6e8ab1',step*.35]].forEach(([value,color,offset])=>{const bar=node('rect',{x:40+index*step+offset,y:195-value/peak*180,width:Math.max(2,step*.28),height:value/peak*180,rx:2,fill:color});const t=document.createElementNS(ns,'title');t.textContent=day.date+': '+value+(offset?' posts':' users');bar.appendChild(t);});
                if(index%Math.max(1,Math.ceil(data.length/7))===0)node('text',{x:42+index*step,y:219,fill:'#9ba6b5','font-size':10},String(day.date).slice(-2));
            });
            host.replaceChildren(svg);status.textContent=data.length ? users.toLocaleString()+' new users · '+posts.toLocaleString()+' new posts this month.' : 'No activity recorded for this month.';
        } catch(error) { if(current!==generation)return;host.replaceChildren();status.textContent='Activity could not load. Try again.';retry.hidden=false; }
    }
    month.addEventListener('change',load);year.addEventListener('change',load);retry.addEventListener('click',load);load();
});
