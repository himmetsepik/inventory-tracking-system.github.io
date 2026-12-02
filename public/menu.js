const toggle = document.querySelector('.menu-toggle');
if (toggle) {
    function showMenu(open) {
        document.body.classList.toggle('folded', !open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Menüyü kapat' : 'Menüyü aç');
    }
    showMenu(localStorage.getItem('stok-menu') !== 'closed');
    toggle.addEventListener('click', () => {
        const open = toggle.getAttribute('aria-expanded') === 'false';
        showMenu(open);
        localStorage.setItem('stok-menu', open ? 'open' : 'closed');
    });
}
