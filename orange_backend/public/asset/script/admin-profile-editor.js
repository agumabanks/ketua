document.addEventListener('DOMContentLoaded',function(){
    const form=document.getElementById('profile-editor-form');
    const tabs=Array.from(document.querySelectorAll('[data-profile-tab]'));
    const panels=Array.from(form.querySelectorAll('[data-profile-panel]'));
    const grid=document.getElementById('profile-photo-grid');
    let dirty=false,submitting=false;
    function changed(){dirty=true;document.querySelectorAll('[data-profile-status]').forEach(label=>{label.textContent='Unsaved changes';label.classList.add('is-dirty');});}
    function selectTab(key,focus=false){
        if(!panels.some(panel=>panel.dataset.profilePanel===key))key='profile';
        panels.forEach(panel=>{panel.hidden=panel.dataset.profilePanel!==key;});
        tabs.forEach(tab=>{const selected=tab.dataset.profileTab===key;tab.setAttribute('aria-selected',String(selected));tab.tabIndex=selected?0:-1;if(selected&&focus)tab.focus();});
    }
    tabs.forEach((tab,index)=>{tab.addEventListener('click',()=>{selectTab(tab.dataset.profileTab);history.replaceState(null,'','#'+tab.dataset.profileTab);});tab.addEventListener('keydown',event=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;event.preventDefault();const next=event.key==='Home'?0:event.key==='End'?tabs.length-1:(index+(event.key==='ArrowRight'?1:-1)+tabs.length)%tabs.length;selectTab(tabs[next].dataset.profileTab,true);});});
    function fromHash(){selectTab(location.hash==='#profile-photos'?'photos':location.hash.slice(1));}
    fromHash();window.addEventListener('hashchange',fromHash);
    const errorFields=JSON.parse(document.querySelector('.profile-editor').dataset.profileErrors||'[]');
    let firstErrorPanel=null;
    errorFields.forEach(key=>{let field=form.elements.namedItem(key);if(!field&&/^(photos|replace_photos|delete_photos|photo_order)(\.|$)/.test(key))field=document.getElementById('new-photos');if(field instanceof HTMLElement){field.classList.add('pe-invalid');field.setAttribute('aria-invalid','true');firstErrorPanel??=field.closest('[data-profile-panel]');}});
    if(firstErrorPanel)selectTab(firstErrorPanel.dataset.profilePanel);

    let invalidTarget=null;
    form.addEventListener('invalid',event=>{if(invalidTarget)return;invalidTarget=event.target;const panel=invalidTarget.closest('[data-profile-panel]');if(panel)selectTab(panel.dataset.profilePanel);requestAnimationFrame(()=>{invalidTarget.focus();invalidTarget=null;});},true);
    form.addEventListener('input',changed);form.addEventListener('change',changed);
    window.addEventListener('beforeunload',event=>{if(dirty&&!submitting){event.preventDefault();event.returnValue='';}});
    function positions(){let active=0;grid.querySelectorAll('.photo-card').forEach(card=>{const removed=card.querySelector('.remove-photo').checked;card.classList.toggle('is-removed',removed);card.querySelector('.photo-position').textContent=removed?'Will be removed':(++active===1?'Main photo':'Photo '+active);card.querySelector('input[type=file]').disabled=removed;card.querySelector('[data-direction=earlier]').disabled=!card.previousElementSibling;card.querySelector('[data-direction=later]').disabled=!card.nextElementSibling;});}
    const order=JSON.parse(grid.dataset.oldOrder||'[]');order.forEach(id=>{const card=Array.from(grid.querySelectorAll('.photo-card')).find(card=>card.dataset.photoId===String(id));if(card)grid.appendChild(card);});
    grid.addEventListener('click',event=>{const button=event.target.closest('.move-photo');if(!button)return;const card=button.closest('.photo-card');if(button.dataset.direction==='earlier'&&card.previousElementSibling)grid.insertBefore(card,card.previousElementSibling);if(button.dataset.direction==='later'&&card.nextElementSibling)grid.insertBefore(card.nextElementSibling,card);positions();changed();});
    grid.addEventListener('change',event=>{positions();const input=event.target;if(input.type==='file'&&input.files[0]){const card=input.closest('.photo-card'),image=card.querySelector('img');if(image.dataset.previewUrl)URL.revokeObjectURL(image.dataset.previewUrl);image.dataset.previewUrl=URL.createObjectURL(input.files[0]);image.src=image.dataset.previewUrl;}});positions();
    const previewUrls=[];
    document.getElementById('new-photos').addEventListener('change',event=>{previewUrls.forEach(url=>URL.revokeObjectURL(url));previewUrls.length=0;const preview=document.getElementById('new-photo-previews');preview.replaceChildren();Array.from(event.target.files).forEach(file=>{const image=document.createElement('img');image.src=URL.createObjectURL(file);previewUrls.push(image.src);image.alt=file.name;image.width=80;image.height=80;image.style.objectFit='cover';image.style.borderRadius='8px';preview.appendChild(image);});});
    form.addEventListener('submit',event=>{const files=Array.from(form.querySelectorAll('input[type=file]:not(:disabled)')).flatMap(input=>Array.from(input.files));if(files.reduce((size,file)=>size+file.size,0)>45*1024*1024){event.preventDefault();selectTab('photos');document.getElementById('save-status').textContent='Upload at most 45 MB per save. Choose fewer photos and save in batches.';return;}submitting=true;document.querySelectorAll('.pe-save-button').forEach(button=>{button.disabled=true;});document.getElementById('save-status').textContent='Saving…';});
});
