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

    // 6. Formulaires POST : au clic, le bouton est bloqué et affiche « Envoi en cours… »
    //    pour empêcher le double envoi. Un envoi annulé (confirm() refusé, contrôle
    //    de saisie qui échoue) ne bloque rien. S'applique à TOUS les formulaires POST.
    const SENDING_LABEL = 'Envoi en cours…';
    const submitControls = (form) => [...form.elements].filter((el) => (
        (el.tagName === 'BUTTON' && (el.type === 'submit')) || (el.tagName === 'INPUT' && el.type === 'submit')
    ));
    const lockForm = (form, submitter) => {
        form.dataset.sending = '1';
        form.setAttribute('aria-busy', 'true');
        const controls = submitControls(form).filter((el) => !el.disabled);
        const main = controls.includes(submitter) ? submitter : controls[0];
        controls.forEach((el) => {
            el.dataset.vroumLocked = '1';
            if (el === main) {
                el.dataset.vroumLabel = el.tagName === 'INPUT' ? el.value : el.innerHTML;
                if (el.tagName === 'INPUT') el.value = SENDING_LABEL; else el.textContent = SENDING_LABEL;
            }
            el.disabled = true;
        });
    };
    const unlockForm = (form) => {
        delete form.dataset.sending;
        form.removeAttribute('aria-busy');
        submitControls(form).filter((el) => el.dataset.vroumLocked === '1').forEach((el) => {
            if (el.dataset.vroumLabel !== undefined) {
                if (el.tagName === 'INPUT') el.value = el.dataset.vroumLabel; else el.innerHTML = el.dataset.vroumLabel;
            }
            delete el.dataset.vroumLabel;
            delete el.dataset.vroumLocked;
            el.disabled = false;
        });
    };
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post') return;
        if (form.dataset.sending === '1') {
            event.preventDefault(); // deuxième envoi pendant que le premier est en cours
            return;
        }
        if (event.defaultPrevented) return; // annulé par un autre script ou par confirm()
        // Désactivation différée d'un tick : le navigateur a alors déjà construit les données
        // du formulaire (un bouton désactivé avant n'enverrait pas son name/value).
        form.dataset.sending = '1';
        setTimeout(() => lockForm(form, event.submitter), 0);
    });
    // Bouton « Retour » : une page restaurée depuis le cache du navigateur ne doit pas
    // rester bloquée sur « Envoi en cours… ».
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) document.querySelectorAll('form[data-sending]').forEach(unlockForm);
    });
})();
