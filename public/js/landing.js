(() => {
    const nav = document.getElementById('siteNav');
    const updateNav = () => {
        if (nav) nav.classList.toggle('scrolled', window.scrollY > 24);
    };
    updateNav();
    window.addEventListener('scroll', updateNav, { passive: true });

    document.querySelectorAll('#mainNav .nav-link, #mainNav .btn').forEach(link => {
        link.addEventListener('click', () => {
            const menu = document.getElementById('mainNav');
            if (menu && menu.classList.contains('show')) {
                bootstrap.Collapse.getOrCreateInstance(menu).hide();
            }
        });
    });
})();