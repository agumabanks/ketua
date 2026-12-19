document.addEventListener('DOMContentLoaded', function () {
    const directory = document.getElementById('user-directory');
    const all = document.getElementById('select-visible-users');
    const boxes = Array.from(directory.querySelectorAll('.select-user'));
    const apply = document.getElementById('apply-user-action');
    function refresh() {
        const count = boxes.filter(box => box.checked).length;
        document.getElementById('selected-user-count').textContent = count + ' selected';
        apply.disabled = count === 0;
        all.checked = boxes.length > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
    }
    all.addEventListener('change', function () { boxes.forEach(box => { box.checked = all.checked; }); refresh(); });
    boxes.forEach(box => box.addEventListener('change', refresh));
    apply.addEventListener('click', async function () {
        const selected = boxes.filter(box => box.checked);
        const action = document.getElementById('bulk-user-action').value;
        const status = document.getElementById('bulk-user-status');
        if (!action) { status.textContent = 'Choose an action first.'; return; }
        if (!window.confirm(action === 'delete' ? 'Permanently delete ' + selected.length + ' accounts? This cannot be undone.' : action.charAt(0).toUpperCase() + action.slice(1) + ' ' + selected.length + ' accounts?')) return;
        const body = new URLSearchParams({action:action});
        selected.forEach(box => body.append('ids[]',box.value));
        apply.disabled = true; status.textContent = 'Applying…';
        try {
            const response = await fetch(directory.dataset.bulkUrl, {method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body:body,signal:AbortSignal.timeout(60000)});
            const result = await response.json();
            if (!response.ok || !result.status) throw new Error(result.message || 'Could not update accounts.');
            window.location.reload();
        } catch (error) { status.textContent = 'Request did not complete. Refresh to check account status before retrying.'; refresh(); }
    });
});
