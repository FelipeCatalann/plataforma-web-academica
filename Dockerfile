# syntax=docker/dockerfile:1

# -----------------------------------------------------------------------------
# Etapa 1: Compilación de assets frontend (React 18 + Tailwind + Vite)
# -----------------------------------------------------------------------------
FROM node:22-slim AS frontend

WORKDIR /app

# Evitar descarga de binarios pesados de E2E (Cypress/Playwright) durante el build
ENV CYPRESS_INSTALL_BINARY=0 \
    PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1

COPY ["Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/package.json", "Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/package-lock.json", "./"]

RUN npm ci --no-audit --no-fund

COPY ["Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/vite.config.js", "Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/tailwind.config.js", "Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/postcss.config.js", "Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/jsconfig.json", "./"]
COPY ["Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/resources", "./resources"]
COPY ["Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/public", "./public"]

RUN npm run build

# -----------------------------------------------------------------------------
# Etapa 2: Servidor web PHP 8.3 + Apache para Laravel 12 (Render / 512 MB RAM)
# -----------------------------------------------------------------------------
FROM php:8.3-apache AS app

WORKDIR /var/www/html

# Extensiones del sistema y de PHP requeridas por PostgreSQL y maatwebsite/excel
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpq-dev \
        libzip-dev \
        libicu-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        gd \
        zip \
        intl \
        opcache \
    && a2enmod rewrite headers deflate expires \
    && rm -rf /var/lib/apt/lists/*

# Composer 2 oficial
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configuración PHP, Apache y MPM Prefork ajustada para contenedores de 512 MB RAM
COPY ["docker/php.ini", "/usr/local/etc/php/conf.d/99-sape.ini"]
COPY ["docker/000-default.conf.template", "/etc/apache2/sites-available/000-default.conf.template"]
COPY ["docker/mpm_prefork.conf", "/etc/apache2/mods-available/mpm_prefork.conf"]
RUN echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

# Instalar dependencias PHP sin dev (aprovechando caché de capas)
COPY ["Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/composer.json", "Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css/composer.lock", "./"]

RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

# Copiar código de la aplicación y assets compilados desde Etapa 1
COPY ["Fase 2/Evidencias Proyecto/Evidencias de sistema Aplicación/sape-css", "."]
COPY --from=frontend /app/public/build ./public/build

# Preparar directorios, optimizar autoload y registrar paquetes
RUN mkdir -p storage/framework/cache/data \
             storage/framework/sessions \
             storage/framework/views \
             storage/logs \
             bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Script de arranque (normalizar fin de línea LF por si se versiona desde Windows)
COPY ["docker/entrypoint.sh", "/usr/local/bin/entrypoint.sh"]
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

ENV PORT=10000
EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
