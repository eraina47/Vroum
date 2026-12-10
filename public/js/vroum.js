/* Vroum — petits comportements du menu (aucune dépendance en plus de Bootstrap). */
(() => {
    // 1. Met en évidence le lien du menu correspondant à la page courante.
    const path = location.pathname.replace(/\/+$/, '') || '/';
    document.querySelectorAll('.site-header a.nav-link[href]').forEach((link) => {
        const href = link.getAttribute('href').replace(/\/+$/, '') || '/';
        if (path === href || (href !== '/' && path.startsWith(href + '/'))) {
            link.classList.add('active');
            link.setAttribute('aria-current', 'page');
        }
    });

    // 2. Ouvre automatiquement Paramètres si la page courante en fait partie.
    const panel = document.getElementById('settingsPanel');
    if (panel && panel.querySelector('a.nav-link.active')) {
        panel.classList.add('show');
        const btn = document.querySelector('[data-bs-target="#settingsPanel"]');
        if (btn) btn.setAttribute('aria-expanded', 'true');
    }

    // 3. Échap ferme le panneau Paramètres.
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !panel || !panel.classList.contains('show')) return;
        if (window.bootstrap) window.bootstrap.Collapse.getOrCreateInstance(panel).hide();
    });

    // 4. Thème clair / sombre (mémorisé dans le navigateur).
    const root = document.documentElement;
    const toggle = document.getElementById('themeToggle');
    const label = toggle ? toggle.querySelector('[data-theme-label]') : null;
    const refresh = () => {
        if (label) label.textContent = root.getAttribute('data-bs-theme') === 'dark' ? 'Mode clair' : 'Mode sombre';
    };
    refresh();
    if (toggle) {
        toggle.addEventListener('click', () => {
            const next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-bs-theme', next);
            try { localStorage.setItem('vroumTheme', next); } catch (e) {}
            refresh();
        });
    }
})();
