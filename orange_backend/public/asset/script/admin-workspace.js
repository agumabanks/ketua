document.addEventListener('DOMContentLoaded', function () {
    const toggle=document.querySelector('.admin-menu-toggle');
    const overlay=document.querySelector('.admin-nav-overlay');
    const launcher=document.getElementById('workspace-launcher');
    const account=document.getElementById('workspace-account');
    const launchToggle=document.getElementById('workspace-launcher-toggle');
    const accountToggle=document.getElementById('workspace-account-toggle');
    const search=document.getElementById('workspace-search');
    const results=document.getElementById('workspace-search-results');
    const mobile=()=>window.matchMedia('(max-width:1024px)').matches;
    function setOpen(open) {
        document.body.classList.toggle(mobile()?'admin-nav-open':'wa-nav-collapsed',mobile()?open:!open);
        toggle.setAttribute('aria-expanded',String(open));
    }
    function closePanels(){launcher.hidden=true;account.hidden=true;results.hidden=true;launchToggle.setAttribute('aria-expanded','false');accountToggle.setAttribute('aria-expanded','false');search.setAttribute('aria-expanded','false');}
    function openPanel(panel,button){const willOpen=panel.hidden;closePanels();panel.hidden=!willOpen;button.setAttribute('aria-expanded',String(willOpen));if(willOpen)panel.querySelector('button,a')?.focus();}
    toggle.addEventListener('click',()=>setOpen(mobile()?!document.body.classList.contains('admin-nav-open'):document.body.classList.contains('wa-nav-collapsed')));
    overlay.addEventListener('click',()=>{setOpen(false);toggle.focus();});
    launchToggle.addEventListener('click',()=>openPanel(launcher,launchToggle));
    accountToggle.addEventListener('click',()=>openPanel(account,accountToggle));
    document.querySelectorAll('[data-open-workspace-launcher]').forEach(button=>button.addEventListener('click',()=>openPanel(launcher,launchToggle)));
    document.querySelectorAll('[data-close-workspace-panel]').forEach(button=>button.addEventListener('click',()=>{closePanels();launchToggle.focus();}));
    document.addEventListener('click',function(event){if(!event.target.closest('.wa-launcher,.wa-account-menu,.wa-search-area,#workspace-launcher-toggle,#workspace-account-toggle,[data-open-workspace-launcher]'))closePanels();});
    document.addEventListener('keydown',function(event){
        if(event.key==='Escape'){const fromLauncher=!launcher.hidden,fromAccount=!account.hidden;closePanels();if(mobile())setOpen(false);if(fromLauncher)launchToggle.focus();else if(fromAccount)accountToggle.focus();else search.blur();}
        if(event.key==='/'&&!event.ctrlKey&&!event.metaKey&&!event.altKey&&!event.target.closest('input,textarea,select,[contenteditable]')){event.preventDefault();search.focus();searchPages();}
    });
    function searchPages(){
        launcher.hidden=true;account.hidden=true;launchToggle.setAttribute('aria-expanded','false');accountToggle.setAttribute('aria-expanded','false');
        const query=search.value.trim().toLocaleLowerCase();let shown=0;
        results.querySelectorAll('[data-search-page]').forEach(link=>{const matches=!query||query.split(/\s+/).every(word=>link.dataset.searchPage.includes(word));link.hidden=!matches;if(matches)shown++;});
        results.querySelector('.wa-search-empty').hidden=shown>0;results.hidden=false;search.setAttribute('aria-expanded','true');
    }
    search.addEventListener('input',searchPages);search.addEventListener('focus',searchPages);
    search.addEventListener('keydown',event=>{if(event.key==='ArrowDown'){event.preventDefault();results.querySelector('a:not([hidden])')?.focus();}});
    results.addEventListener('keydown',event=>{if(!['ArrowDown','ArrowUp'].includes(event.key))return;event.preventDefault();const links=Array.from(results.querySelectorAll('a:not([hidden])'));let next=links.indexOf(document.activeElement)+(event.key==='ArrowDown'?1:-1);if(next<0)search.focus();else links[next%links.length]?.focus();});
    function markCurrent(){
        const links=Array.from(document.querySelectorAll('[data-workspace-page]'));
        const current=new URL(window.location.href);
        const exact=links.find(link=>{const url=new URL(link.href);return url.pathname===current.pathname&&url.search===current.search&&url.hash===current.hash;});
        if(exact){links.forEach(link=>link.removeAttribute('aria-current'));exact.setAttribute('aria-current','page');}
    }
    document.querySelectorAll('#admin-sidebar a').forEach(link=>link.addEventListener('click',()=>{if(mobile())setOpen(false);}));
    window.addEventListener('hashchange',markCurrent);markCurrent();
    window.matchMedia('(max-width:1024px)').addEventListener('change',()=>{document.body.classList.remove('admin-nav-open','wa-nav-collapsed');toggle.setAttribute('aria-expanded',String(!mobile()));});
    toggle.setAttribute('aria-expanded',String(!mobile()));
});
