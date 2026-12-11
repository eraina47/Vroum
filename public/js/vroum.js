/* Vroum — petits comportements du menu (aucune dépendance en plus de Bootstrap). */
(() => {
    const connectionBanner = document.getElementById('connection-banner');
    const showConnection = (online, announce = false) => {
        if (!connectionBanner) return;
        connectionBanner.classList.toggle('d-none', online && !announce);
        connectionBanner.querySelector('[aria-hidden="true"]').textContent = online ? '✓' : '⚠';
        connectionBanner.querySelector('[data-connection-text]').textContent = online
            ? connectionBanner.dataset.online : connectionBanner.dataset.offline;
    };
    window.addEventListener('offline', () => showConnection(false));
    window.addEventListener('online', () => {
        showConnection(true, true);
        setTimeout(() => connectionBanner?.classList.add('d-none'), 3500);
    });
    if (!navigator.onLine) showConnection(false);

    const reservationForm = document.getElementById('reservation-form');
    if (reservationForm) {
        const retryMessage = document.getElementById('reservation-network-message');
        const retryButton = document.getElementById('reservation-retry');
        let reservationSending = false;
        reservationForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (reservationSending) return;
            reservationSending = true;
            retryMessage.classList.add('d-none');
            try {
                const response = await fetch(reservationForm.action, {
                    method: 'POST', body: new FormData(reservationForm), credentials: 'same-origin',
                    headers: { 'X-Requested-With': 'fetch' },
                });
                if (!response.ok) {
                    const html = await response.text();
                    history.replaceState(null, '', response.url);
                    document.open(); document.write(html); document.close();
                    return;
                }
                location.assign(response.url);
            } catch (error) {
                retryMessage.classList.remove('d-none');
                retryButton.focus();
            } finally {
                reservationSending = false;
            }
        });
        retryButton?.addEventListener('click', () => reservationForm.requestSubmit());
    }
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

    // 3. Clavier : à l'ouverture de Paramètres au clavier, le focus entre dans le panneau
    //    (il suit le menu dans la page) ; Échap le ferme et rend le focus au bouton.
    const opener = document.querySelector('[data-bs-target="#settingsPanel"]');
    let openedByKeyboard = false;
    if (panel && opener) {
        opener.addEventListener('click', (event) => { openedByKeyboard = event.detail === 0; });
        panel.addEventListener('shown.bs.collapse', () => {
            if (openedByKeyboard) panel.querySelector('a, button')?.focus();
        });
    }
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !panel || !panel.classList.contains('show')) return;
        if (window.bootstrap) window.bootstrap.Collapse.getOrCreateInstance(panel).hide();
        if (opener && panel.contains(document.activeElement)) opener.focus();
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

    // 6. Envoi des formulaires : le bouton est bloqué et affiche le message de l'action
    //    (attribut data-loading : « Connexion en cours… », « Réservation en cours… »),
    //    ce qui empêche le double envoi. Un envoi annulé (confirm() refusé, contrôle de
    //    saisie qui échoue) ne bloque rien. Tous les formulaires POST sont concernés, et
    //    les formulaires GET qui ont un data-loading (recherche, filtres).
    const DEFAULT_LABEL = 'Traitement en cours…';
    const submitControls = (form) => [...form.elements].filter((el) => (
        (el.tagName === 'BUTTON' && (el.type === 'submit')) || (el.tagName === 'INPUT' && el.type === 'submit')
    ));
    const lockForm = (form, submitter) => {
        form.dataset.sending = '1';
        form.setAttribute('aria-busy', 'true');
        const controls = submitControls(form).filter((el) => !el.disabled);
        const main = controls.includes(submitter) ? submitter : controls[0];
        const loading = main?.dataset.loading || DEFAULT_LABEL;
        controls.forEach((el) => {
            el.dataset.vroumLocked = '1';
            if (el === main) {
                el.dataset.vroumLabel = el.tagName === 'INPUT' ? el.value : el.innerHTML;
                if (el.tagName === 'INPUT') el.value = loading; else el.textContent = loading;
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
        if (!(form instanceof HTMLFormElement)) return;
        if (form.method.toLowerCase() !== 'post' && !form.querySelector('[type="submit"][data-loading]')) return;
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
    // rester bloquée sur un message « … en cours ».
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) document.querySelectorAll('form[data-sending]').forEach(unlockForm);
    });

    // 7. Erreurs de saisie : chaque message est relié à son champ (lu par les lecteurs
    //    d'écran) et le premier champ en erreur reçoit le focus.
    document.querySelectorAll('.is-invalid').forEach((field, index) => {
        const message = field.parentElement.querySelector('.invalid-feedback');
        if (!message) return;
        message.id ||= `erreur-${field.id || index}`;
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', `${field.getAttribute('aria-describedby') || ''} ${message.id}`.trim());
    });
    document.querySelector('main .is-invalid')?.focus();
})();
