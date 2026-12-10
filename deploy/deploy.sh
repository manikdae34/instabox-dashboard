#!/usr/bin/env bash
#
# instabox — idempotent installer for a Linux server.
#
# Copies public/ into the web root, fixes ownership/permissions, validates the
# PHP files, generates the PWA icons if they are missing, and (optionally)
# installs the nginx site config.
#
# Usage:
#   sudo ./deploy/deploy.sh [options]
#
# Options:
#   --web-root DIR   Web root (default: /var/www/serverinfo)
#   --owner USER     File owner (default: www-data)
#   --group GROUP    File group (default: www-data)
#   --nginx          Install/enable the nginx server block + snippets
#   --no-icons       Do not regenerate PWA icons
#   -h, --help       Show this help
#
set -Eeuo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC="$ROOT/public"

WEB_ROOT="/var/www/serverinfo"
OWNER="www-data"
GROUP="www-data"
INSTALL_NGINX=0
MAKE_ICONS=1

log()  { printf '\033[1;31m▸\033[0m %s\n' "$*"; }
ok()   { printf '\033[1;32m✓\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m!\033[0m %s\n' "$*"; }
die()  { printf '\033[1;31m✗ %s\033[0m\n' "$*" >&2; exit 1; }

while [[ $# -gt 0 ]]; do
    case "$1" in
        --web-root) WEB_ROOT="${2:?--web-root needs a value}"; shift 2 ;;
        --owner)    OWNER="${2:?--owner needs a value}";       shift 2 ;;
        --group)    GROUP="${2:?--group needs a value}";       shift 2 ;;
        --nginx)    INSTALL_NGINX=1; shift ;;
        --no-icons) MAKE_ICONS=0;    shift ;;
        -h|--help)  sed -n '2,25p' "$0" | sed 's/^# \{0,1\}//'; exit 0 ;;
        *) die "Unknown option: $1" ;;
    esac
done

[[ $EUID -eq 0 ]] || die "Run as root (sudo ./deploy/deploy.sh)"
[[ -d "$SRC" ]]    || die "Cannot find $SRC — run this from the repository"
command -v php >/dev/null || die "PHP CLI not found. Install php-cli."

log "Installing instabox into $WEB_ROOT"

# ---------------------------------------------------------------- copy files
install -d -m 755 "$WEB_ROOT"

if command -v rsync >/dev/null; then
    rsync -a --delete \
        --exclude 'cache/*.png' \
        --exclude 'cache/*.tmp' \
        "$SRC/" "$WEB_ROOT/"
else
    warn "rsync not found — using cp"
    cp -a "$SRC/." "$WEB_ROOT/"
fi

install -d -m 775 "$WEB_ROOT/cache"

# ---------------------------------------------------------------- ownership
chown -R "$OWNER:$GROUP" "$WEB_ROOT"
find "$WEB_ROOT" -type d -exec chmod 755 {} +
find "$WEB_ROOT" -type f -exec chmod 644 {} +
chmod 775 "$WEB_ROOT/cache"

# ---------------------------------------------------------------- validate
log "Validating PHP syntax"
for f in index.php og.php lib/system.php api/metrics.php api/health.php; do
    if ! php -l "$WEB_ROOT/$f" >/dev/null 2>&1; then
        php -l "$WEB_ROOT/$f" || true
        die "Syntax error in $f — live files were replaced, fix and re-run"
    fi
done
ok "PHP syntax OK"

# ---------------------------------------------------------------- icons
if [[ $MAKE_ICONS -eq 1 && ! -f "$WEB_ROOT/assets/icons/icon-512.png" ]]; then
    if php -r 'exit(extension_loaded("gd") ? 0 : 1);'; then
        log "Generating PWA icons"
        sudo -u "$OWNER" php "$ROOT/bin/make-icons.php" "$WEB_ROOT/assets/icons"
        chmod 644 "$WEB_ROOT"/assets/icons/*.png
    else
        warn "php-gd is missing — icons not generated (apt install php-gd)"
    fi
fi

# ---------------------------------------------------------------- nginx
if [[ $INSTALL_NGINX -eq 1 ]]; then
    command -v nginx >/dev/null || die "nginx is not installed"

    log "Installing nginx configuration"
    install -d -m 755 /etc/nginx/snippets
    install -m 644 "$ROOT/deploy/nginx/snippets/og-route.conf"  /etc/nginx/snippets/og-route.conf
    install -m 644 "$ROOT/deploy/nginx/snippets/pwa.conf"       /etc/nginx/snippets/pwa.conf
    install -m 644 "$ROOT/deploy/nginx/snippets/api.conf"       /etc/nginx/snippets/api.conf

    # Point the template at the real web root and PHP-FPM socket
    FPM_SOCK="$(ls /run/php/php*-fpm.sock 2>/dev/null | head -n1 || true)"
    [[ -n "$FPM_SOCK" ]] || FPM_SOCK="/run/php/php8.4-fpm.sock"

    sed -e "s|/var/www/serverinfo|$WEB_ROOT|g" \
        -e "s|unix:/run/php/php8.4-fpm.sock|unix:$FPM_SOCK|g" \
        "$ROOT/deploy/nginx/serverinfo.conf" > /etc/nginx/sites-available/serverinfo
    chmod 644 /etc/nginx/sites-available/serverinfo

    ln -sfn /etc/nginx/sites-available/serverinfo /etc/nginx/sites-enabled/serverinfo

    nginx -t
    systemctl reload nginx
    ok "nginx reloaded"
fi

ok "Deployed to $WEB_ROOT"

cat <<EOF

Next steps
──────────
1. HTTPS with Cloudflare Tunnel (recommended):
     sudo systemctl enable --now cloudflared-quick
     sudo journalctl -u cloudflared-quick -n 50 --no-pager | grep trycloudflare

   Or install a permanent tunnel unit:
     sudo install -m 644 deploy/systemd/cloudflared-named.service /etc/systemd/system/

2. Verify locally:
     curl -sI http://127.0.0.1/ | head -1
     curl -sI http://127.0.0.1/og.png | head -1
     curl -sI http://127.0.0.1/manifest.webmanifest | grep -i content-type

3. If you changed CSS/JS/icons, bump VERSION in public/sw.js and re-deploy.

EOF
