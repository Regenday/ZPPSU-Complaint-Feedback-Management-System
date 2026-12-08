(function () {
    const pairs = [
        ['sidebar', 'studentMenuToggle', 'open'],
        ['hcSidebar', 'hcToggle', 'open'],
        ['stSidebar', 'stToggle', 'open'],
        ['rpSidebar', 'rpToggle', 'open'],
        ['fbSidebar', 'fbMenuToggle', 'fb-sidebar-open']
    ];

    pairs.forEach(([sidebarId, toggleId, openClass]) => {
        const sidebar = document.getElementById(sidebarId);
        if (!sidebar) return;
        const toggle = document.getElementById(toggleId);
        if (!toggle) return;

        let backdrop = document.getElementById('sidebarBackdrop');
        if (!backdrop) {
            backdrop = document.createElement('div');
            backdrop.className = 'student-navigation-backdrop';
            backdrop.id = 'studentNavigationBackdrop';
            backdrop.setAttribute('aria-hidden', 'true');
            document.body.appendChild(backdrop);
        } else {
            backdrop.classList.add('student-navigation-backdrop');
        }

        const close = () => {
            sidebar.classList.remove(openClass);
            backdrop.classList.remove('show');
            backdrop.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('student-navigation-open');
            toggle.setAttribute('aria-expanded', 'false');
            toggle.setAttribute('aria-label', 'Open navigation');
        };

        toggle.addEventListener('click', () => {
            const isOpen = sidebar.classList.toggle(openClass);
            backdrop.classList.toggle('show', isOpen);
            backdrop.setAttribute('aria-hidden', String(!isOpen));
            document.body.classList.toggle('student-navigation-open', isOpen);
            toggle.setAttribute('aria-expanded', String(isOpen));
            toggle.setAttribute('aria-label', isOpen ? 'Close navigation' : 'Open navigation');
        });
        backdrop.addEventListener('click', close);
        sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', close));
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') close();
        });
    });
})();
