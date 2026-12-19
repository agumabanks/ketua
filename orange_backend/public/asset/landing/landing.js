(() => {
    const toggle = document.querySelector('.menu-toggle');
    const navigation = document.getElementById('main-nav');
    if (!toggle || !navigation) return;

    toggle.hidden = false;
    document.documentElement.classList.add('nav-ready');

    function closeMenu() {
        navigation.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.querySelector('.menu-label').textContent = 'Menu';
    }

    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', String(open));
        navigation.classList.toggle('is-open', open);
        toggle.querySelector('.menu-label').textContent = open ? 'Close' : 'Menu';
    });

    navigation.addEventListener('click', event => {
        if (event.target.closest('a')) closeMenu();
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            closeMenu();
            toggle.focus();
        }
    });

    document.addEventListener('click', event => {
        if (!event.target.closest('.site-header')) closeMenu();
    });

    window.matchMedia('(min-width: 761px)').addEventListener('change', closeMenu);
})();
