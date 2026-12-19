document.addEventListener('DOMContentLoaded', function () {
    const page = document.querySelector('.user-details');
    if (!page) return;
    document.querySelectorAll('.sideBarli').forEach(function (item) { item.classList.remove('activeLi'); });
    const menu = document.querySelector('.usersSideA');
    if (menu) menu.classList.add('activeLi');
    let busy = false;
    page.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-user-action], [data-content-action]');
        if (!button || busy || !window.confirm(button.dataset.confirm)) return;
        const payload = new URLSearchParams();
        const isContent = Boolean(button.dataset.contentAction);
        payload.set(isContent ? button.dataset.contentKey : 'user_id', isContent ? button.dataset.contentId : page.dataset.userId);
        const status = document.getElementById('user-action-status');
        busy = true;
        button.disabled = true;
        try {
            const response = await fetch(button.dataset.userAction || button.dataset.contentAction, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                body: payload, signal: AbortSignal.timeout(30000)
            });
            const result = await response.json();
            if (!response.ok || result.status !== true) throw new Error(result.message || 'The change could not be completed.');
            if (button.dataset.deleteAccount) window.location.assign(page.dataset.usersUrl);
            else window.location.reload();
        } catch (error) {
            status.textContent = error.name === 'TimeoutError' ? 'The request timed out. Refresh to check the latest state before trying again.' : (error.message || 'Unable to connect. Please refresh and try again.');
            status.style.display = 'block';
            status.scrollIntoView({ block: 'center', behavior: 'smooth' });
            busy = false;
            button.disabled = false;
        }
    });
});
