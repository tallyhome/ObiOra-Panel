function initInfrastructureToggle() {
    const toggle = document.getElementById('infra-toggle');
    const panel = document.getElementById('infra-nav');
    if (!toggle || !panel) {
        return;
    }

    const storageKey = 'obiora.sidebar.infrastructure';
    const forceOpen = toggle.dataset.forceOpen === '1';

    const setOpen = (open) => {
        panel.classList.toggle('show', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.querySelector('.infra-chevron')?.classList.toggle('is-open', open);
        try {
            localStorage.setItem(storageKey, open ? '1' : '0');
        } catch {
            /* ignore */
        }
    };

    let open = forceOpen;
    if (!forceOpen) {
        try {
            open = localStorage.getItem(storageKey) === '1';
        } catch {
            open = false;
        }
    }
    setOpen(open);

    toggle.addEventListener('click', () => {
        setOpen(!panel.classList.contains('show'));
    });
}

function initMobileSidebar() {
    const sidebar = document.getElementById('obiora-sidebar');
    const backdrop = document.querySelector('[data-obiora-sidebar-close]');
    const toggle = document.querySelector('[data-obiora-sidebar-toggle]');
    if (!sidebar || !toggle) {
        return;
    }

    const setOpen = (open) => {
        document.body.classList.toggle('obiora-sidebar-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (backdrop) {
            backdrop.hidden = !open;
        }
    };

    toggle.addEventListener('click', () => {
        setOpen(!document.body.classList.contains('obiora-sidebar-open'));
    });
    backdrop?.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setOpen(false);
        }
    });
    sidebar.querySelectorAll('a.nav-link').forEach((link) => {
        link.addEventListener('click', () => {
            if (window.matchMedia('(max-width: 991.98px)').matches) {
                setOpen(false);
            }
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initInfrastructureToggle();
    initMobileSidebar();
});
