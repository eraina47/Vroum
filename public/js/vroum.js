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

    // 5. Recherche à la frappe : attend 400 ms après la dernière touche, puis ne remplace
    //    que les résultats (le curseur reste dans le champ).
    const searchForm = document.getElementById('catalog-search');
    if (searchForm) {
        let timer = null;
        let request = null;
        const cancel = () => {
            clearTimeout(timer);
            if (request) request.abort();
        };
        const search = async () => {
            const url = `${searchForm.getAttribute('action')}?${new URLSearchParams(new FormData(searchForm))}`;
            request = new AbortController();
            try {
                const response = await fetch(url, { signal: request.signal });
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const results = page.getElementById('catalog-results');
                if (!response.ok || !results) {
                    location.assign(url);
                    return;
                }
                document.getElementById('catalog-results').replaceChildren(...results.childNodes);
                history.replaceState(null, '', url);
            } catch (error) {
                if (error.name !== 'AbortError') location.assign(url);
            }
        };
        searchForm.addEventListener('input', (event) => {
            if (!event.target.matches('[data-debounce]')) return;
            cancel();
            timer = setTimeout(search, 400);
        });
        searchForm.addEventListener('submit', cancel);
    }
})();
