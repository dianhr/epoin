(function () {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    if (!sidebar || !overlay) return;

    const body = document.body;
    const mobileQuery = window.matchMedia('(max-width: 768px)');
    const toggleButtons = Array.from(document.querySelectorAll('.mobile-menu-btn, .menu-btn'))
        .filter(function (button) {
            return (button.getAttribute('onclick') || '').includes('toggleSidebar');
        });
    const closeButtons = Array.from(sidebar.querySelectorAll('[onclick*="closeSidebar"]'));

    body.classList.add('guru-sidebar-page');

    function syncAccessibility() {
        const isOpen = mobileQuery.matches
            ? sidebar.classList.contains('active')
            : !body.classList.contains('sidebar-collapsed');

        sidebar.setAttribute('aria-hidden', String(!isOpen));
        sidebar.inert = !isOpen;

        toggleButtons.forEach(function (button) {
            button.setAttribute('aria-controls', 'sidebar');
            button.setAttribute('aria-expanded', String(isOpen));
            button.setAttribute(
                'aria-label',
                mobileQuery.matches
                    ? (isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi')
                    : (isOpen ? 'Minimalkan menu navigasi' : 'Tampilkan menu navigasi')
            );

            const icon = button.querySelector('i');
            if (icon) {
                icon.className = mobileQuery.matches
                    ? (isOpen ? 'fas fa-xmark' : 'fas fa-bars')
                    : (isOpen ? 'fas fa-angles-left' : 'fas fa-angles-right');
            }
        });
    }

    let savedScrollY = 0;

    function closeSidebar() {
        const wasOpen = body.classList.contains('sidebar-open');
        sidebar.classList.remove('active');
        overlay.classList.remove('active');
        body.classList.remove('sidebar-open');
        body.style.top = '';
        if (wasOpen && mobileQuery.matches && savedScrollY > 0) {
            window.scrollTo(0, savedScrollY);
        }
        syncAccessibility();
    }

    function toggleSidebar() {
        if (mobileQuery.matches) {
            if (sidebar.classList.contains('active')) {
                closeSidebar();
            } else {
                savedScrollY = window.scrollY || window.pageYOffset || 0;
                body.style.top = '-' + savedScrollY + 'px';
                sidebar.classList.add('active');
                overlay.classList.add('active');
                body.classList.add('sidebar-open');
                syncAccessibility();
            }
            return;
        }

        body.classList.toggle('sidebar-collapsed');
        syncAccessibility();
    }

    toggleButtons.forEach(function (button) {
        button.removeAttribute('onclick');
        button.addEventListener('click', toggleSidebar);
    });

    closeButtons.forEach(function (button) {
        button.removeAttribute('onclick');
        button.addEventListener('click', closeSidebar);
    });

    overlay.removeAttribute('onclick');
    overlay.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') closeSidebar();
    });

    document.querySelectorAll('#sidebar a[href]:not([href^="#"])').forEach(function (link) {
        link.addEventListener('click', closeSidebar);
    });

    sidebar.addEventListener('shown.bs.collapse', function (event) {
        if (!mobileQuery.matches) return;

        const items = event.target.querySelectorAll('.menu-item[href]');
        const lastItem = items[items.length - 1];
        const menu = sidebar.querySelector('.sidebar-menu');
        if (!lastItem || !menu) return;

        requestAnimationFrame(function () {
            const menuRect = menu.getBoundingClientRect();
            const itemRect = lastItem.getBoundingClientRect();
            const bottomGap = itemRect.bottom - menuRect.bottom;

            if (bottomGap > 0) {
                menu.scrollTop += bottomGap + 16;
            } else if (itemRect.top < menuRect.top) {
                menu.scrollTop -= menuRect.top - itemRect.top + 16;
            }
        });
    });

    mobileQuery.addEventListener('change', function () {
        closeSidebar();
    });

    window.toggleSidebar = toggleSidebar;
    window.closeSidebar = closeSidebar;
    syncAccessibility();
})();
