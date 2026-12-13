const root = document.documentElement;

document.querySelectorAll('[data-offline-nav]').forEach((link) => {
    const onlineUrl = link.href;
    const updateHref = () => link.href = navigator.onLine ? onlineUrl : link.dataset.offlineNav;
    window.addEventListener('online', updateHref);
    window.addEventListener('offline', updateHref);
    updateHref();
});

document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    const update = () => {
        const isDark = (root.dataset.theme ?? root.dataset.systemTheme) === 'dark';
        button.setAttribute('aria-label', isDark ? 'Aktifkan tema terang' : 'Aktifkan tema gelap');
    };

    button.addEventListener('click', () => {
        const nextTheme = (root.dataset.theme ?? root.dataset.systemTheme) === 'dark' ? 'light' : 'dark';
        root.dataset.theme = nextTheme;
        try {
            localStorage.setItem('forestguard-theme', nextTheme);
        } catch {}
        update();
        document.dispatchEvent(new Event('forestguard:theme'));
    });
    new MutationObserver(update).observe(root, { attributes: true, attributeFilter: ['data-system-theme'] });
    update();
});

const toast = document.getElementById('app-toast');
if (toast) {
    const closeToast = () => toast.remove();
    toast.querySelector('[data-toast-close]')?.addEventListener('click', closeToast);
    window.setTimeout(() => {
        if (!toast.matches(':focus-within, :hover')) closeToast();
    }, 3200);
}

const confirmation = document.getElementById('crud-confirmation');
if (confirmation) {
    let pendingForm;
    let submitter;
    confirmation.addEventListener('close', () => {
        pendingForm = undefined;
        submitter = undefined;
    });
    confirmation.querySelector('[data-confirm-cancel]').addEventListener('click', () => confirmation.close());
    confirmation.querySelector('[data-confirm-continue]').addEventListener('click', () => {
        const form = pendingForm;
        const button = submitter;
        if (!form) return;
        confirmation.close();
        if (form.noValidate || button?.formNoValidate || form.reportValidity()) {
            form.dataset.confirmed = 'true';
            form.requestSubmit(button ?? undefined);
        }
    });
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') {
                delete form.dataset.confirmed;
                return;
            }
            event.preventDefault();
            pendingForm = form;
            submitter = event.submitter;
            confirmation.querySelector('#crud-confirmation-message').textContent = form.dataset.confirm;
            confirmation.showModal();
        });
    });
}

const clusterConfirmation = document.querySelector('[data-cluster-confirmation]');
if (clusterConfirmation?.showModal) {
    clusterConfirmation.removeAttribute('open');
    clusterConfirmation.showModal();
    clusterConfirmation.addEventListener('cancel', (event) => {
        event.preventDefault();
        clusterConfirmation.querySelector('[dusk="cluster-cancel"]').click();
    });
}

document.querySelectorAll('[data-map-card]').forEach((card) => {
    const button = card.querySelector('[data-map-fullscreen]');
    if (!card.requestFullscreen || !document.fullscreenEnabled) {
        button.hidden = true;
        return;
    }
    button.addEventListener('click', async () => {
        try {
            if (document.fullscreenElement === card) await document.exitFullscreen();
            else await card.requestFullscreen();
        } catch {
            button.focus();
        }
    });
    card.addEventListener('fullscreenchange', () => {
        const isFullscreen = document.fullscreenElement === card;
        button.setAttribute('aria-label', isFullscreen ? 'Tutup layar penuh' : 'Peta layar penuh');
        requestAnimationFrame(() => window.dispatchEvent(new Event('resize')));
    });
});

document.querySelectorAll('[data-feature-tabs]').forEach((group) => {
    const tabs = [...group.querySelectorAll('[data-feature-tab]')];
    const panels = [...group.querySelectorAll('[data-feature-panel]')];
    tabs[0].parentElement.setAttribute('role', 'tablist');
    tabs.forEach((tab, index) => {
        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panels[index].id);
        panels[index].setAttribute('role', 'tabpanel');
        panels[index].setAttribute('aria-labelledby', tab.id);
        panels[index].tabIndex = 0;
    });
    const activate = (index) => {
        tabs.forEach((tab, position) => {
            tab.tabIndex = index === position ? 0 : -1;
            tab.setAttribute('aria-selected', String(index === position));
            panels[position].hidden = index !== position;
        });
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', (event) => {
            event.preventDefault();
            activate(index);
        });
        tab.addEventListener('keydown', (event) => {
            const next = {
                ArrowLeft: (index + tabs.length - 1) % tabs.length,
                ArrowRight: (index + 1) % tabs.length,
                Home: 0,
                End: tabs.length - 1,
            }[event.key];
            if (next === undefined) return;
            event.preventDefault();
            activate(next);
            tabs[next].focus();
        });
    });
    activate(Math.max(0, panels.findIndex((panel) => `#${panel.id}` === location.hash)));
});

if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            entry.target.classList.add('fg-in-view');
            observer.unobserve(entry.target);
        }
    }, { threshold: .12 });
    document.querySelectorAll('.fg-landing-section > .fg-bound').forEach((section) => observer.observe(section));
}
