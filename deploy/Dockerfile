# instabox — self-contained container image
# Build from the repository root:
#   docker build -f deploy/Dockerfile -t instabox-dashboard .
# Run:
#   docker run --rm -p 8080:80 instabox-dashboard

FROM php:8.4-apache

# GD with FreeType (for the dynamic OG image)
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libpng-dev curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd \
    && rm -rf /var/lib/apt/lists/*

# Allow .htaccess (rewrite for /og.png, cache deny) and sensible headers
RUN a2enmod rewrite headers expires \
    && printf '%s\n' \
        'ServerName localhost' \
        '<Directory /var/www/html>' \
        '    AllowOverride All' \
        '    Options -Indexes' \
        '</Directory>' \
        > /etc/apache2/conf-available/instabox.conf \
    && a2enconf instabox

COPY public/ /var/www/html/

RUN mkdir -p /var/www/html/cache \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s \
    CMD curl -fsS http://127.0.0.1/ >/dev/null || exit 1
