# instabox — Server Dashboard

A single-file PHP dashboard that shows live health and configuration of the machine it runs on: uptime, load average, memory, disk, CPU, PHP runtime, and network details. Built for small VPS boxes, homelabs, and any server you want to peek at from a browser.

It ships with live auto-refreshing metrics, a persisted light/dark theme, an animated preloader, a scroll-progress “back to top” button, a JSON API, an auto-generated social share image, and full PWA support (installable + offline shell).

![instabox dashboard in light mode](docs/screenshots/light.png)

## Features

- **Dependency-free PHP** — no Composer, no database, no external JS, no third-party CDNs. Fonts are self-hosted WOFF2 with a system-font fallback.
- **Live metrics from the kernel** — `/proc/uptime`, `/proc/loadavg`, `/proc/meminfo`, `/proc/cpuinfo`, `disk_*_space()`, `/etc/os-release`.
- **Live dashboard** — polls `/api/metrics` every 10 s while the tab is visible, pauses in the background, and backs off to 60 s on failure. Load, memory and storage get sparklines seeded from the in-page session (nothing is stored server-side). Toggle with the **Live** button, the <kbd>L</kbd> key, or just hit **Refresh** / <kbd>R</kbd> for an in-place update that preserves your scroll position.
- **Health summary** — memory, disk and load are graded against the same 75 % / 90 % thresholds as the cards; the hero chip and `/api/health` report `ok`, `warn` or `crit`.
- **JSON API** — `/api/metrics` returns the full reading, `/api/health` returns a monitoring-friendly summary with proper `200`/`503` status codes and an optional `?format=text` mode.
- **Responsive** — fluid layout from 360 px phones to ultrawide monitors.
- **Light / dark mode** — follows the OS on first visit, remembers the choice in `localStorage`, no flash on load. Deep-link with `?theme=dark` or `?theme=light`.
- **Page preloader** — brand mark + progress bar, with a 4-second failsafe so it can never trap a visitor.
- **Back-to-top with scroll progress ring** — appears after 380 px, fills as you scroll, smooth-scrolls home.
- **Dynamic OG image** — `/og.png` is rendered by GD (1200×630) with the live hostname, OS, PHP, uptime, CPU, memory and disk numbers. Cached for 60 s with ETag/304 support. Looks like this in a chat or social preview:

  ![generated social card](docs/screenshots/og-card.png)

- **Environment-aware copy** — the delivery card only claims Cloudflare, TLS or a tunnel when the request actually came through one; direct HTTP gets an explicit warning instead.
- **PWA** — installable on desktop and mobile, service worker serves a cached shell offline, branded `offline.html` fallback, maskable icons, app shortcuts.
- **Accessible** — skip link, visible focus rings, `aria-live` status announcements, 44 px touch targets, reduced-motion support.
- **Hardened defaults** — security headers, dotfile deny, cache directory blocked from the web, `lib/` include-only, PHP errors off by default in production.

| Desktop dark | Mobile |
|---|---|
| ![dark mode](docs/screenshots/dark.png) | ![mobile](docs/screenshots/mobile-dark.png) |

## Requirements

| Requirement | Minimum | Notes |
|---|---|---|
| PHP | 8.1+ | 8.4 recommended. Extensions: `gd` (for `/og.png`), `mbstring` (bundled with most builds). |
| Web server | nginx or Apache | Any server that can run PHP-FPM/CGI. |
| OS | Linux | Reads `/proc` and `/etc/os-release`. |
| Fonts | — | Montserrat + Open Sans WOFF2 are bundled under the SIL OFL in `public/assets/fonts/`. |

No database, no build step, no Node.js. Run `php bin/selftest.php` after editing the library to check collectors, formatters and health thresholds.

## Quick start (local)

```bash
git clone https://github.com/manikdae34/instabox-dashboard.git
cd instabox-dashboard

# PHP built-in server — enough for a first look
php -S 127.0.0.1:8080 -t public

# open http://127.0.0.1:8080/
# JSON API: http://127.0.0.1:8080/api/metrics.php
# social card: http://127.0.0.1:8080/og.png (clean URLs need nginx/Apache)
```

For the complete experience (clean `/og.png` URL, correct MIME types, service worker scope) use nginx or Apache — see **[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)**.

## Project layout

```
.
├── public/                     # document root — deploy this directory
│   ├── index.php               # dashboard (markup + CSS + JS in one file)
│   ├── lib/system.php          # shared metric collectors, formatters, health
│   ├── api/
│   │   ├── metrics.php         # GET /api/metrics — full JSON reading
│   │   └── health.php          # GET /api/health  — ok/warn/crit + HTTP 503
│   ├── og.php                  # dynamic social card generator
│   ├── sw.js                   # service worker (offline shell)
│   ├── offline.html            # offline fallback page
│   ├── manifest.webmanifest    # PWA manifest
│   ├── .htaccess               # Apache rewrites (API, /og.png, guards)
│   ├── assets/
│   │   ├── fonts/              # self-hosted WOFF2 (web) + TTF (OG) + OFL
│   │   ├── icons/              # PWA / favicon PNGs
│   │   └── shots/              # manifest screenshots
│   └── cache/                  # generated OG images (runtime, git-ignored)
├── bin/
│   ├── make-icons.php          # regenerates the PNG icon set from the brand mark
│   └── selftest.php            # dependency-free library sanity checks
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

- **Metrics, formatters and health thresholds** — `public/lib/system.php`. Both the page and the API read from `system_metrics()` / `health_report()`; change the warn/crit cut-offs in `metric_tone()` (defaults 75 % / 90 %) and everything stays consistent.
- **Brand name** — search for `instabox` (header, preloader, footer). The OG wordmark is in `og.php`.
- **Colors / typography** — the `:root` and `[data-theme="dark"]` blocks at the top of the `<style>` section. Change `--red`, `--slate`, `--bg`, `--footer-bg`, and the font stacks there and the whole theme follows.
- **Credit line** — the `.credit` block in the footer and the `$credit` string in `og.php`.
- **Polling cadence** — `liveDelay()` in `index.php` (10 s base, exponential backoff).
- **Icons** — `php bin/make-icons.php public/assets/icons` (requires `php-gd`), after editing the glyph geometry in that script.

## JSON API

| Endpoint | Purpose |
|---|---|
| `GET /api/metrics` | Full reading: host, OS, protocol, uptime, load, CPU, memory, disk, network, health checks. `Cache-Control: no-store`. |
| `GET /api/health` | Monitoring summary. `200` for `ok`/`warn`, `503` for `crit`. `Retry-After: 30` on critical. |
| `GET /api/health?format=text` | Human-readable block, ideal for `curl -fsS` in a cron job or uptime monitor. |
| `GET /api/metrics?pretty` | Pretty-printed JSON for debugging. |

```bash
curl -fsS https://your-host/api/health?format=text || echo "server needs attention"

# prometheus-style textfile
curl -fsS https://your-host/api/metrics | jq '{
  load_1m: .load."1m",
  memory_percent: .memory.percent,
  disk_percent: .disk.percent,
  status: .status.overall
}'
```

Both endpoints are read-only and expose the same data as the dashboard. Apply the same access controls you use for the page.

### Service worker versioning

`sw.js` caches assets under `ib-shell-v<version>`. After changing CSS, markup, fonts, or icons, bump `VERSION` in `public/sw.js` (e.g. `v1.1.0` → `v1.1.1`) so installed clients drop the old cache on their next visit. The app version is `APP_VERSION` in `public/lib/system.php` and is shown in the footer.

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
