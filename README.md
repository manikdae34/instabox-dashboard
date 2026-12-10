# instabox — Server Dashboard

A single-file PHP dashboard that shows live health and configuration of the machine it runs on: uptime, load average, memory, disk, CPU, PHP runtime, and network details. Built for small VPS boxes, homelabs, and any server you want to peek at from a browser.

It ships with a persisted light/dark theme, an animated preloader, a scroll-progress “back to top” button, an auto-generated social share image, and full PWA support (installable + offline shell).

![instabox dashboard in light mode](docs/screenshots/light.png)

## Features

- **Zero dependencies** — one PHP file, no Composer, no database, no external JS. Fonts load from Google Fonts with a system-font fallback.
- **Live metrics from the kernel** — `/proc/uptime`, `/proc/loadavg`, `/proc/meminfo`, `/proc/cpuinfo`, `disk_*_space()`, `/etc/os-release`.
- **Responsive** — fluid layout from 360 px phones to ultrawide monitors.
- **Light / dark mode** — follows the OS on first visit, remembers the choice in `localStorage`, no flash on load. Deep-link with `?theme=dark` or `?theme=light`.
- **Page preloader** — brand mark + progress bar, with a 4-second failsafe so it can never trap a visitor.
- **Back-to-top with scroll progress ring** — appears after 380 px, fills as you scroll, smooth-scrolls home.
- **Dynamic OG image** — `/og.png` is rendered by GD (1200×630) with the live hostname, OS, PHP, uptime, CPU, memory and disk numbers. Cached for 60 s with ETag/304 support. Looks like this in a chat or social preview:

  ![generated social card](docs/screenshots/og-card.png)

- **PWA** — installable on desktop and mobile, service worker serves a cached shell offline, branded `offline.html` fallback, maskable icons, app shortcuts.
- **Hardened defaults** — security headers, dotfile deny, cache directory blocked from the web, PHP errors off by default in production.

| Desktop dark | Mobile |
|---|---|
| ![dark mode](docs/screenshots/dark.png) | ![mobile](docs/screenshots/mobile-dark.png) |

## Requirements

| Requirement | Minimum | Notes |
|---|---|---|
| PHP | 8.1+ | 8.4 recommended. Extensions: `gd` (for `/og.png`), `mbstring` (bundled with most builds). |
| Web server | nginx or Apache | Any server that can run PHP-FPM/CGI. |
| OS | Linux | Reads `/proc` and `/etc/os-release`. |
| Fonts | DejaVu fallback | Bundled Montserrat/Open Sans are included in `public/assets/fonts/`. |

No database, no build step, no Node.js.

## Quick start (local)

```bash
git clone https://github.com/manikdae34/instabox-dashboard.git
cd instabox-dashboard

# PHP built-in server — enough for a first look
php -S 127.0.0.1:8080 -t public

# open http://127.0.0.1:8080/
# the OG image is at http://127.0.0.1:8080/og.php (the /og.png rewrite needs nginx/Apache)
```

For the complete experience (clean `/og.png` URL, correct MIME types, service worker scope) use nginx or Apache — see **[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)**.

## Project layout

```
.
├── public/                     # document root — deploy this directory
│   ├── index.php               # dashboard (HTML + CSS + JS in one file)
│   ├── og.php                  # dynamic social card generator
│   ├── sw.js                   # service worker (offline shell)
│   ├── offline.html            # offline fallback page
│   ├── manifest.webmanifest    # PWA manifest
│   ├── .htaccess               # Apache rewrite for /og.png + cache protection
│   ├── assets/
│   │   ├── fonts/              # Montserrat + Open Sans (for the OG image)
│   │   └── icons/              # PWA / favicon PNGs
│   └── cache/                  # generated OG images (runtime, git-ignored)
├── bin/
│   └── make-icons.php          # regenerates the PNG icon set from the brand mark
├── deploy/
│   ├── deploy.sh               # idempotent installer for a Linux server
│   ├── nginx/                  # server block + snippets
│   ├── systemd/                # Cloudflare Tunnel units
│   └── Dockerfile, docker-compose.yml
└── docs/
    ├── DEPLOYMENT.md           # step-by-step guide (nginx, Apache, Docker, tunnels)
    └── screenshots/
```

## Configuration

Everything lives in `public/index.php`:

- **Brand name** — search for `instabox` (header, preloader, footer). The OG wordmark is in `og.php`.
- **Colors / typography** — the `:root` and `[data-theme="dark"]` blocks at the top of the `<style>` section. Change `--red`, `--slate`, `--bg`, `--footer-bg`, and the font stacks there and the whole theme follows.
- **Credit line** — the `.credit` block in the footer and the `$credit` string in `og.php`.
- **Icons** — `php bin/make-icons.php public/assets/icons` (requires `php-gd`), after editing the glyph geometry in that script.

### Service worker versioning

`sw.js` caches assets under `ib-shell-v<version>`. After changing CSS, markup, or icons, bump `VERSION` in `public/sw.js` (e.g. `v1.0.1` → `v1.0.2`) so installed clients drop the old cache on their next visit.

## Deployment

Full instructions — Debian/Ubuntu packages, nginx and Apache configs, permissions, HTTPS via Cloudflare Tunnel or Let’s Encrypt, systemd, verification, updates and troubleshooting — are in **[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)**.

The short version on a Debian-family server:

```bash
sudo apt install nginx php8.4-fpm php8.4-gd
sudo ./deploy/deploy.sh          # copies public/ to /var/www/serverinfo, sets permissions
sudo install deploy/nginx/serverinfo.conf /etc/nginx/sites-available/serverinfo
sudo ln -s /etc/nginx/sites-available/serverinfo /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

Then put HTTPS in front of it with a Cloudflare Tunnel or certbot. Nothing else is required.

## Security notes

This page is **read-only** and only exposes information already visible to any local shell user, but it does reveal hostname, kernel, PHP version, disk usage and internal IP. Treat it as an internal tool:

- Put it behind HTTPS (Cloudflare Tunnel or Let’s Encrypt).
- Restrict access with Cloudflare Access, an nginx `allow`/`deny` list, or HTTP basic auth if it is on a public hostname.
- Keep `display_errors` off; the page itself guards against notices.

## License

[MIT](LICENSE) © 2026 Md. Manik Sarker — [maniksarker.com](https://maniksarker.com/)

You are free to use, modify, and redistribute it, including commercially. A link back is appreciated but not required.
