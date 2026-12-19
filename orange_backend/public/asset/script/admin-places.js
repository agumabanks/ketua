document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('place-search');
    const status = document.getElementById('place-status');
    const cards = Array.from(document.querySelectorAll('[data-place-card]'));
    const chips = Array.from(document.querySelectorAll('[data-place-category]'));
    let category = 'all';
    function filter() {
        let visible = 0;
        cards.forEach(function (card) {
            const state = status.value;
            const matchesStatus = state === 'all' || (state === 'live' ? card.dataset.live === '1' : state === 'draft' ? card.dataset.live === '0' : card.dataset.status === state);
            const matches = matchesStatus && (category === 'all' || card.dataset.category === category) && card.dataset.search.includes(search.value.trim().toLocaleLowerCase());
            card.hidden = !matches;
            if (matches) visible++;
        });
        document.getElementById('place-no-results').hidden = !cards.length || visible > 0;
        document.getElementById('place-filter-summary').textContent = cards.length ? visible + ' of ' + cards.length + ' listings shown' : '';
    }
    search.addEventListener('input', filter); status.addEventListener('change', filter);
    chips.forEach(function (chip) { chip.addEventListener('click', function () { category = chip.dataset.placeCategory; chips.forEach(item => { const selected=item===chip;item.classList.toggle('is-selected',selected);item.setAttribute('aria-pressed',String(selected)); }); filter(); }); chip.setAttribute('aria-pressed',String(chip.classList.contains('is-selected'))); });
    document.getElementById('reset-place-filters').addEventListener('click',function () { search.value='';status.value='all';chips[0].click();search.focus(); });
    document.querySelectorAll('.ps-property-photo img').forEach(function (image) { function fallback(){image.hidden=true;image.parentElement.querySelector('.ps-photo-placeholder').hidden=false;} image.addEventListener('error',fallback);if(image.complete && !image.naturalWidth)fallback(); });
    filter();
    const editor = document.getElementById('place-editor');
    if (editor && typeof editor.showModal === 'function') {
        editor.removeAttribute('open'); editor.showModal();
        editor.addEventListener('cancel',function (event) { event.preventDefault();window.location.assign(editor.dataset.closeUrl); });
        editor.addEventListener('click',function (event) { if(event.target===editor){const rect=editor.getBoundingClientRect();if(event.clientX<rect.left)window.location.assign(editor.dataset.closeUrl);} });
    }
    const collection=document.getElementById('listing-category');
    if(collection)collection.addEventListener('change',function(){document.getElementById('listing-unit').value={stay:'night',date:'person',spa:'session'}[collection.value];});
});
