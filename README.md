<p align="center">
  <img src="docs/assets/obiora-logo-banner.png" alt="ObiOra Panel" width="640">
</p>

<h1 align="center">ObiOra Panel</h1>

<p align="center">
  Plateforme moderne de gestion de serveurs Linux (seedbox) — Laravel 12, Livewire 3, Bootstrap 5.3.
</p>

<p align="center">
  <strong>Version actuelle : v4.4.1</strong>
</p>

## Aperçu

SeedBox Panel + MultiServer, monitoring VPS & sites web, hébergement, bases de données, Docker, mail (Postfix/DKIM/webmail), serveurs de jeu, Doctor & Suite, Crash Analyzer et Security.

<p align="center">
  <img src="docs/assets/promo/promo-systeme-reseaux.png" alt="ObiOra — Seedbox Panel MultiServer & Infrastructure" width="900">
</p>

<p align="center">
  <img src="docs/assets/promo/promo-systeme-dashboard.png" alt="ObiOra — Dashboard MultiServer" width="900">
</p>

<p align="center">
  <img src="docs/assets/promo/promo-systeme-modules.png" alt="ObiOra — Modules du système" width="720">
</p>

<p align="center">
  <img src="docs/assets/promo/promo-systeme-security.png" alt="ObiOra — Security & Ops" width="900">
</p>

<details>
<summary>Marketplace (apps gratuites)</summary>
<br>
<p align="center">
  <img src="docs/assets/promo/promo-qbittorrent.png" alt="qBittorrent" width="280">
  <img src="docs/assets/promo/promo-plex.png" alt="Plex" width="280">
  <img src="docs/assets/promo/promo-jellyfin.png" alt="Jellyfin" width="280">
</p>
<p align="center">
  <img src="docs/assets/promo/promo-filebrowser.png" alt="FileBrowser" width="280">
  <img src="docs/assets/promo/promo-nextcloud.png" alt="Nextcloud" width="280">
</p>
</details>

## Stack

- Laravel 12 + PHP 8.3+
- Livewire 3 + Vue 3 (monitoring)
- Bootstrap 5.3 + ApexCharts
- Laravel Reverb (temps réel, opt-in)
- MySQL/MariaDB + Redis
- API REST (Sanctum) + agent slave + **ObiOra Doctor** (`ObiOra-Doctor/`)

## OS supportés (installation)

| Distribution | Versions |
|---|---|
| Debian | 12, 13 |
| Ubuntu | 22.04, 24.04 |
| AlmaLinux | 8, 9, 10 |
| Rocky Linux | 8, 9, 10 |

## Installation

```bash
bash <(curl -fsSL https://raw.githubusercontent.com/tallyhome/ObiOra-Panel/main/install/install.sh)
```

Options : `--domain`, `--email`, `--docker`, `--ftp`, `--tag`, `--dir`

Voir [docs/architecture/PHASE-2.md](docs/architecture/PHASE-2.md)

## Mise à jour serveur

La voie officielle est **Licence & MAJ** dans le panel. Le script `install/update-panel.sh` applique **composer, `php artisan migrate --force`, assets et post-deploy** — aucun accès SSH/root n’est requis pour l’utilisateur.

En secours (hébergeur / ops uniquement) :

```bash
cd /opt/obiora-panel
git fetch --tags origin
git checkout -f v4.4.1
bash install/update-panel.sh 0 4.2.0
```

Ne pas `systemctl restart php-fpm` ni `systemctl restart obiora-queue` pendant la MAJ (502 Livewire / job tué). Le script utilise `reload` via `update-recover.sh`.

`QUEUE_CONNECTION=database` : `DB_QUEUE_RETRY_AFTER` doit rester **≥ 1900** (job MAJ timeout 1800 s).

Diagnostic : `curl -sS http://127.0.0.1/panel-health` (localhost = JSON complet ; ailleurs = statut minimal, sauf `OBIORA_HEALTH_TOKEN`).

## Développement local

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm install && npm run build
php artisan serve
# Optionnel Reverb : php artisan reverb:start
```

## Plan de versions

| Phase | Version | Contenu |
|---|---|---|
| 1 | v1.0.1 | Architecture, modules, migrations core |
| 2 | v1.1.0 | Script d'installation automatique |
| 3 | v1.2.0 | Dashboard Livewire + Auth + Multi-serveurs |
| 4 | v1.3.0 | Slave installer + Services systemd |
| 5 | v1.4.0 | Sites web (Nginx, PHP, SSL) |
| 6 | v1.5.0 | Bases de données MySQL/MariaDB |
| 7 | v1.6.0 | Docker |
| 8 | v1.7.0 | Sauvegardes |
| 9 | v1.8.0+ | Plugins / Marketplace |
| 10 | v1.9.0 | AdminLicence & Mises à jour |
| **11** | **v2.0.0** | **Reverb temps réel + modules stub UI + polish monitoring** |
| **12** | **v2.0.1** | **Assistant IA + sidebar Infrastructure repliable** |
| **13** | **v2.1.0** | **Modules métier Infrastructure, Doctor/Suite, IA enrichie** |
| **14** | **v4.1.0** | **2FA, UI SSL/Firewall/Nginx/PHP, backups planifiés, mail, jeux** |
| **15** | **v4.2.0** | **Mail maps/quotas/SPF, jeux isolés, FTP/DNS/Apache/SSL, durcissement** |
| **16** | **v4.3.0** | **Keepalived VIP, Wings, console TTY, SpamAssassin, Bind live, templates OS** |
| **17** | **v4.4.0** | **Quota CrashHunter 5 Go, rétention spool/bundles, dry-run** |
| **18** | **v4.4.1** | **Scan sécurité : progression réelle et échec visible** |

## Documentation

**Manuel utilisateur (HTML)** : ouvrez [`Doc/index.html`](Doc/index.html) — installation VPS, cPanel, Webuzo, autres panels, configuration et utilisation.

- [Architecture Phase 1](docs/architecture/PHASE-1.md)
- [Installation Phase 2](docs/architecture/PHASE-2.md)
- [Dashboard & Multi-serveurs Phase 3](docs/architecture/PHASE-3.md)
- [Services & Slave Phase 4](docs/architecture/PHASE-4.md)
- [Sites web Phase 5](docs/architecture/PHASE-5.md)
- [Bases de données Phase 6](docs/architecture/PHASE-6.md)
- [Docker Phase 7](docs/architecture/PHASE-7.md)
- [Sauvegardes Phase 8](docs/architecture/PHASE-8.md)
- [Marketplace Phase 9](docs/architecture/PHASE-9.md)
- [AdminLicence Phase 10](docs/architecture/PHASE-10.md)
- [Reverb temps réel Phase 11](docs/architecture/PHASE-11.md)
- [Assistant IA Phase 12](docs/architecture/PHASE-12.md)
- [Modules métier & Suite Phase 13](docs/architecture/PHASE-13.md)

## Licence

Propriétaire — voir [LICENSE](LICENSE).
