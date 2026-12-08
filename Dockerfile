FROM node:24-bookworm-slim AS frontend
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build
FROM php:8.4-apache AS web
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libonig-dev libzip-dev unzip tesseract-ocr tesseract-ocr-eng && docker-php-ext-install pdo_pgsql mbstring zip && a2enmod rewrite && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --prefer-dist --optimize-autoloader && chown -R www-data:www-data storage bootstrap/cache && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf
COPY --from=frontend /app/public/build public/build
RUN chmod -R a+rX /var/www/html

# Optional target for private staging. The normal final target remains the web image.
FROM debian:bookworm-slim AS pob-build
RUN apt-get update && apt-get install -y --no-install-recommends git ca-certificates gcc libc6-dev make curl && rm -rf /var/lib/apt/lists/*
WORKDIR /build
COPY deploy/pob/build.sh .
RUN sh build.sh

FROM web AS pob-staging
RUN apt-get update && apt-get install -y --no-install-recommends python3 libseccomp2 && rm -rf /var/lib/apt/lists/*
COPY --from=pob-build /jail /opt/pob-jail
COPY resources/pob/compare.lua /opt/pob-jail/compare.lua
COPY deploy/pob/broker.py /usr/local/lib/pob-broker.py
COPY deploy/pob/start.sh /usr/local/bin/start-pob-staging
CMD ["sh", "/usr/local/bin/start-pob-staging"]

FROM web AS default
