const NAV = [
    { href: 'index.html', label: 'Accueil' },
    { group: 'Installer' },
    { href: 'prerequis.html', label: 'Prérequis' },
    { href: 'installer-vps.html', label: 'VPS / dédié' },
    { group: 'Autres panneaux' },
    { href: 'panneaux.html', label: 'Vue d’ensemble' },
    { href: 'cpanel.html', label: 'cPanel / WHM' },
    { href: 'webuzo.html', label: 'Webuzo' },
    { href: 'autres-panels.html', label: 'Plesk, DirectAdmin…' },
    { group: 'Après l’install' },
    { href: 'configuration.html', label: 'Configuration' },
    { href: 'utilisation.html', label: 'Utilisation' },
    { href: 'faq.html', label: 'FAQ' },
];

function currentPage() {
    const file = (location.pathname.split('/').pop() || 'index.html').toLowerCase();
    return file === '' ? 'index.html' : file;
}

function renderSidebar() {
    const aside = document.getElementById('sidebar');
    if (!aside) {
        return;
    }

    const page = currentPage();
    let html = `
      <div class="brand">
        <img src="../docs/assets/obiora-logo-banner.png" alt="ObiOra Panel" width="220" height="48">
        <span class="tag">Documentation</span>
      </div>
    `;

    for (const item of NAV) {
        if (item.group) {
            html += `<div class="nav-group">${item.group}</div>`;
            continue;
        }
        const active = item.href === page ? ' active' : '';
        html += `<a class="nav-link${active}" href="${item.href}">${item.label}</a>`;
    }

    aside.innerHTML = html;
}

function enhanceCodeBlocks() {
    document.querySelectorAll('pre').forEach((pre) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'copy-btn';
        btn.textContent = 'Copier';
        btn.addEventListener('click', async () => {
            const text = pre.querySelector('code')?.innerText || pre.innerText;
            try {
                await navigator.clipboard.writeText(text.trim());
                btn.textContent = 'Copié';
                setTimeout(() => { btn.textContent = 'Copier'; }, 1400);
            } catch {
                btn.textContent = 'Ctrl+C';
            }
        });
        pre.appendChild(btn);
    });
}

function setupMobileNav() {
    const btn = document.getElementById('menu-btn');
    const overlay = document.getElementById('overlay');
    const close = () => document.body.classList.remove('nav-open');

    btn?.addEventListener('click', () => document.body.classList.toggle('nav-open'));
    overlay?.addEventListener('click', close);
    document.querySelectorAll('.sidebar a').forEach((a) => a.addEventListener('click', close));
}

document.addEventListener('DOMContentLoaded', () => {
    renderSidebar();
    enhanceCodeBlocks();
    setupMobileNav();
});
