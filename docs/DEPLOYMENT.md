# Deployment guide

This guide takes instabox from a fresh Linux server to a working HTTPS dashboard. It covers nginx (recommended), Apache, Docker, and three ways to get TLS. Every command is copy-paste ready for Debian/Ubuntu; notes for other distributions follow each section.

- [1. What you need](#1-what-you-need)
- [2. Choose a deployment model](#2-choose-a-deployment-model)
- [3. Debian / Ubuntu with nginx](#3-debian--ubuntu-with-nginx)
- [4. HTTPS](#4-https)
- [5. Apache instead of nginx](#5-apache-instead-of-nginx)
- [6. Docker](#6-docker)
- [7. Updating a deployment](#7-updating-a-deployment)
- [8. Configuration](#8-configuration)
- [9. Troubleshooting](#9-troubleshooting)
- [10. Security checklist](#10-security-checklist)
- [11. Uninstall](#11-uninstall)

---

## 1. What you need

| Component | Version | Why |
|---|---|---|
| Linux | any modern distro | reads `/proc` and `/etc/os-release` |
| PHP | 8.1+ (8.4 recommended) | `php-fpm` + CLI |
| `php-gd` | matching PHP version | renders `/og.png` |
| nginx or Apache | recent | serves the site, rewrites `/og.png` |
| `cloudflared` *(optional)* | latest | HTTPS without opening ports |
| `certbot` *(optional)* | latest | HTTPS with Let’s Encrypt |

The dashboard has **no database and no build step**. `public/` is the entire document root.

> **Shared hosting:** if you only have FTP/cPanel, upload the contents of `public/` into `public_html` and make sure `mod_rewrite` is available for the `.htaccess`. Everything works; just skip the systemd and tunnel steps.

---

## 2. Choose a deployment model

| Model | Public URL | Ports open | Best for |
|---|---|---|---|
| **Cloudflare named tunnel** | `https://dashboard.example.com` | none | permanent, behind Cloudflare Access |
| **Cloudflare quick tunnel** | `https://random.trycloudflare.com` | none | demos, temporary access (URL changes on restart) |
| **VPS + Let’s Encrypt** | `https://dashboard.example.com` | 80, 443 | classic setup, no Cloudflare |
| **Docker** | whatever you map | as needed | reproducible/portable |

All four are documented below.

---

## 3. Debian / Ubuntu with nginx

### 3.1 Install packages

Debian 13 (trixie) — PHP 8.4 is the default:

```bash
sudo apt update
sudo apt install -y nginx php8.4-fpm php8.4-gd git
```

Debian 12 uses `php8.2-fpm php8.2-gd`, Ubuntu 24.04 uses `php8.3-fpm php8.3-gd`. Substitute the version below wherever `8.4` appears.

Verify GD is loaded (needed for the social card):

```bash
php -m | grep -i '^gd$'
```

### 3.2 Get the code

```bash
sudo mkdir -p /var/www
sudo git clone https://github.com/manikdae34/instabox-dashboard.git /opt/instabox
cd /opt/instabox
```

### 3.3 Deploy the files

The installer copies `public/` to the web root, fixes permissions, validates syntax, generates icons if needed, and can install the nginx config:

```bash
sudo ./deploy/deploy.sh --nginx
```

What it does:

1. `rsync public/ → /var/www/serverinfo` (keeps the generated `cache/*.png`)
2. `chown www-data:www-data`, directories `755`, files `644`, `cache/ 775`
3. `php -l` on `index.php` and `og.php`
4. generates `assets/icons/*` when missing (`php-gd` required)
5. writes `/etc/nginx/sites-available/serverinfo`, symlinks it into `sites-enabled`, runs `nginx -t`, reloads nginx

If you prefer to do it by hand:

```bash
sudo install -d -o www-data -g www-data /var/www/serverinfo
sudo rsync -a --exclude 'cache/*.png' public/ /var/www/serverinfo/
sudo install -d -m 775 -o www-data -g www-data /var/www/serverinfo/cache
```

Then install the config manually:

```bash
sudo install -m 644 deploy/nginx/snippets/og-route.conf /etc/nginx/snippets/og-route.conf
sudo install -m 644 deploy/nginx/snippets/pwa.conf      /etc/nginx/snippets/pwa.conf
sudo install -m 644 deploy/nginx/snippets/api.conf      /etc/nginx/snippets/api.conf
sudo install -m 644 deploy/nginx/serverinfo.conf        /etc/nginx/sites-available/serverinfo
sudo ln -sfn /etc/nginx/sites-available/serverinfo /etc/nginx/sites-enabled/serverinfo
```

Two lines in `/etc/nginx/sites-available/serverinfo` may need editing:

```nginx
root /var/www/serverinfo;                          # your web root
fastcgi_pass unix:/run/php/php8.4-fpm.sock;        # your FPM socket
```

Find the real socket with `ls /run/php/`. Then:

```bash
sudo nginx -t && sudo systemctl reload nginx
sudo systemctl enable --now php8.4-fpm nginx
```

> **Already have a default site?** `serverinfo.conf` uses `listen 80 default_server`. Remove `default_server` (or delete `sites-enabled/default`) if another vhost already claims it.

### 3.4 Verify

```bash
curl -sI http://127.0.0.1/ | head -1                 # HTTP/1.1 200 OK
curl -sI http://127.0.0.1/og.png | head -3           # HTTP/1.1 200 OK + image/png
curl -sI http://127.0.0.1/manifest.webmanifest | grep -i content-type
curl -sI http://127.0.0.1/sw.js | grep -i cache-control
curl -s  http://127.0.0.1/api/health                 # {"status":"ok",...}
curl -s  http://127.0.0.1/api/health?format=text     # OK All systems operational
curl -sI http://127.0.0.1/api/metrics | grep -i cache-control   # no-store
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1/lib/system.php  # 404
```

Expected:

```
Content-Type: application/manifest+json
Cache-Control: no-cache, must-revalidate
```

### 3.5 First visit

Open `http://<server-ip>/`. You should see the hero with a green health chip, the quickbar with hostname/uptime/IP/PHP, and the three sections. Values refresh every 10 seconds while the tab is visible; the **Live** control pauses it. The footer credit links to [maniksarker.com](https://maniksarker.com/).

If the page loads but `/og.png` is blank, see [Troubleshooting](#9-troubleshooting).

---

## 4. HTTPS

Pick **one** of the following.

### 4.1 Cloudflare named tunnel (recommended)

Requires a domain on Cloudflare. No inbound ports needed.

```bash
# install cloudflared
curl -L https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64.deb -o /tmp/cloudflared.deb
sudo dpkg -i /tmp/cloudflared.deb

# authenticate and create a tunnel
cloudflared tunnel login
cloudflared tunnel create instabox
cloudflared tunnel route dns instabox dashboard.example.com
```

Run it as a service:

```bash
sudo install -m 644 deploy/systemd/cloudflared-named.service /etc/systemd/system/
sudo install -d -m 700 /etc/cloudflared
printf 'TUNNEL_TOKEN=%s\n' '<token from Cloudflare dashboard>' | sudo tee /etc/cloudflared/tunnel.env >/dev/null
sudo chmod 600 /etc/cloudflared/tunnel.env
sudo systemctl daemon-reload
sudo systemctl enable --now cloudflared-named
```

In the Cloudflare dashboard → **Zero Trust → Networks → Tunnels → instabox → Public hostname**, set:

| Field | Value |
|---|---|
| Subdomain | `dashboard` |
| Domain | `example.com` |
| Service type | `HTTP` |
| URL | `127.0.0.1:80` |

Cloudflare terminates TLS, so the page automatically reports **HTTPS** (it reads `X-Forwarded-Proto`).

Optional but strongly recommended: add a **Cloudflare Access** application for the hostname so only your email can open the dashboard.

### 4.2 Cloudflare quick tunnel (no account)

```bash
curl -L https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64.deb -o /tmp/cloudflared.deb
sudo dpkg -i /tmp/cloudflared.deb

sudo install -m 644 deploy/systemd/cloudflared-quick.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now cloudflared-quick
```

Get the public URL:

```bash
sudo journalctl -u cloudflared-quick -n 50 --no-pager | grep -o 'https://[a-z0-9-]*\.trycloudflare\.com'
```

> The URL is **ephemeral**: it changes whenever the service restarts. Good for a quick share, not for an installed PWA or a bookmarked link. Use 4.1 for anything permanent.

### 4.3 Let’s Encrypt with certbot

Requires a DNS `A`/`AAAA` record pointing at the server and ports 80/443 reachable.

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d dashboard.example.com
```

Certbot edits the nginx vhost, adds the TLS block and a redirect from HTTP, and installs a renewal timer (`systemctl list-timers | grep certbot`). After this, `$_SERVER['HTTPS']` is set and the badge reports HTTPS.

For a hostname that is **not** the vhost’s `server_name`, update `server_name dashboard.example.com;` in the vhost first.

---

## 5. Apache instead of nginx

```bash
sudo apt install -y apache2 libapache2-mod-php8.4 php8.4-gd
sudo a2enmod rewrite headers expires
sudo systemctl restart apache2
sudo ./deploy/deploy.sh --web-root /var/www/html
```

`public/.htaccess` (copied by the installer) handles:

- `RewriteRule ^og\.png$ og.php` → clean social-card URL
- `RewriteRule ^cache/ - [R=404]` → cache never served
- cache headers for `sw.js` and `manifest.webmanifest`
- `.webmanifest` MIME type and dotfile denial

Requirements: `AllowOverride All` for the document root (Debian default is `None`):

```apache
<Directory /var/www/html>
    AllowOverride All
    Options -Indexes
</Directory>
```

Put that in `/etc/apache2/sites-available/000-default.conf` (inside `<VirtualHost>`) or a `conf-available` file, then `sudo systemctl reload apache2`.

On RHEL/Alma/Rocky use `dnf install httpd php php-gd`; the `.htaccess` works the same once `AllowOverride All` is set.

---

## 6. Docker

```bash
git clone https://github.com/manikdae34/instabox-dashboard.git
cd instabox-dashboard

# option A — compose
docker compose -f deploy/docker-compose.yml up -d --build

# option B — plain docker
docker build -f deploy/Dockerfile -t instabox-dashboard .
docker run -d --name instabox -p 8080:80 --restart unless-stopped instabox-dashboard
```

Open `http://localhost:8080/`. The image is `php:8.4-apache` with GD compiled in, `mod_rewrite` enabled, and `.htaccess` honored.

> Inside a container the dashboard reports the **container’s** hostname, IP, memory and disk — that is expected. For host metrics, run it on the host instead.

To publish it through a tunnel from the host, point cloudflared at `http://127.0.0.1:8080`.

---

## 7. Updating a deployment

```bash
cd /opt/instabox
sudo git pull
sudo ./deploy/deploy.sh --nginx        # or --web-root /var/www/html for Apache
```

Before deploying **any change to CSS, markup, JS, fonts, or icons**, bump the service worker version so installed clients drop the old cache:

```bash
# public/sw.js
const VERSION = 'v1.1.0';   # → v1.1.1
```

The page shows a “Dashboard updated to the latest version” toast when the new worker takes control.

Clear the generated social card if you changed its layout or credit:

```bash
sudo rm -f /var/www/serverinfo/cache/*.png
```

Rollback:

```bash
sudo git checkout <previous-tag-or-commit>
sudo ./deploy/deploy.sh --nginx
```

---

## 8. Configuration

All settings are in `public/index.php`:

| What | Where |
|---|---|
| Brand name (`instabox`) | header, preloader, footer, title |
| Theme colors | `:root { … }` and `[data-theme="dark"] { … }` in the `<style>` block |
| Fonts | `--head` / `--text` variables + the Google Fonts `<link>` |
| Credit | the `.credit` block in the footer |
| Sections | `.section` blocks: `#overview`, `#infrastructure`, `#network` |

`public/og.php` mirrors the brand: wordmark, colors, and the `$credit` line at the bottom of the card.

`public/manifest.webmanifest` holds the app name, `start_url`, theme/background colors, shortcuts and icons.

Regenerate the PNG icons after editing `bin/make-icons.php`:

```bash
sudo -u www-data php bin/make-icons.php /var/www/serverinfo/assets/icons
```

### Environment notes

- **Timezone** — the clock is deliberately UTC (server time). Change `time()` usage only if you need another zone.
- **Protocol** — reads `X-Forwarded-Proto`, then `HTTPS`. Works behind Cloudflare, load balancers and reverse proxies without changes.
- **Metrics** — if `/proc` is unavailable (restricted shared hosting), values fall back gracefully instead of erroring.

---

## 9. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| **502 Bad Gateway** | wrong PHP-FPM socket | `ls /run/php/` and match `fastcgi_pass`; `systemctl status php8.4-fpm` |
| **Blank page / 500** | PHP fatal error | `sudo tail -50 /var/log/nginx/serverinfo.error.log`; run `php -l public/index.php` |
| **`/og.png` returns 500** | `php-gd` missing | `php -m \| grep gd`; `sudo apt install php8.4-gd && sudo systemctl restart php8.4-fpm` |
| **`/og.png` is blank or 404** | nginx snippet not included | confirm `include snippets/og-route.conf;` in the vhost; `sudo nginx -t && sudo systemctl reload nginx` |
| **`/api/metrics` 404** | API snippet not included | add `include snippets/api.conf;` (Apache: `.htaccess` rewrites enabled); reload |
| **`/api/health` returns 503** | a metric crossed the critical threshold | check the `checks` array; this is expected signalling for uptime monitors |
| **Live chip says “Reconnecting”** | polling request failed | verify `/api/metrics` directly; the dashboard retries with backoff up to 60 s |
| **OG image is stale** | 60 s cache per hostname | wait, or `sudo rm -f /var/www/serverinfo/cache/*.png` |
| **Manifest served as `application/octet-stream`** | `pwa.conf` not included | add `include snippets/pwa.conf;`, reload nginx; on Apache ensure `.htaccess` is allowed |
| **Changes don’t appear** | service worker cache | bump `VERSION` in `sw.js`, reload twice; DevTools → Application → Service Workers → Update |
| **“Install app” button never shows** | insecure origin | PWA install requires HTTPS (or `localhost`), plus a valid manifest and an active service worker |
| **Page is HTTP behind a proxy** | proxy doesn’t send `X-Forwarded-Proto` | configure the proxy to forward it, or serve directly with TLS |
| **Cache permission denied** | wrong ownership | `sudo chown -R www-data:www-data /var/www/serverinfo && sudo chmod 775 /var/www/serverinfo/cache` |
| **Wrong hostname/IP in Docker** | container namespace | expected; run on the host for host metrics |
| **`git pull` says dirty tree** | generated cache files tracked | they are ignored; `sudo rm -f public/cache/*.png` |

Useful logs:

```bash
sudo tail -f /var/log/nginx/serverinfo.error.log
sudo tail -f /var/log/nginx/serverinfo.access.log
sudo journalctl -u php8.4-fpm -n 100 --no-pager
sudo journalctl -u cloudflared-quick -n 50 --no-pager
```

---

## 10. Security checklist

The page is read-only but exposes hostname, kernel, PHP version, disk usage and internal IP.

- [ ] Serve over **HTTPS** (Cloudflare Tunnel or Let’s Encrypt).
- [ ] Restrict who can reach it — one of:
  - **Cloudflare Access** policy on the hostname (best, if using Cloudflare)
  - nginx allow-list:
    ```nginx
    location / {
        allow 203.0.113.42;
        allow 10.0.0.0/8;
        deny all;
        try_files $uri $uri/ /index.php?$query_string;
    }
    ```
  - HTTP basic auth:
    ```bash
    sudo apt install apache2-utils
    sudo htpasswd -c /etc/nginx/.htpasswd admin
    ```
    ```nginx
    location / {
        auth_basic "Restricted";
        auth_basic_user_file /etc/nginx/.htpasswd;
        try_files $uri $uri/ /index.php?$query_string;
    }
    ```
- [ ] Keep `public/cache/` non-listable (already denied in the shipped configs).
- [ ] Keep PHP’s `display_errors` **off** in production (`php.ini`).
- [ ] Update PHP and `cloudflared` regularly (`unattended-upgrades` is a good default).
- [ ] Do not commit `.env` files or credentials (`.gitignore` covers them).

---

## 11. Uninstall

```bash
# stop services
sudo systemctl disable --now cloudflared-named cloudflared-quick 2>/dev/null || true
sudo rm -f /etc/systemd/system/cloudflared-*.service

# remove the site
sudo rm -f /etc/nginx/sites-enabled/serverinfo /etc/nginx/sites-available/serverinfo
sudo rm -f /etc/nginx/snippets/og-route.conf /etc/nginx/snippets/pwa.conf /etc/nginx/snippets/api.conf
sudo nginx -t && sudo systemctl reload nginx

# remove the files
sudo rm -rf /var/www/serverinfo /opt/instabox
```

Packages (`nginx`, `php*-fpm`, `php*-gd`, `cloudflared`, `certbot`) are left in place; remove them with your package manager if nothing else uses them.
