# -----------------------------------------------------------------------------
# Easy!Appointments (fork barberia) - Imagen de producción
#
# Basada en la receta de la imagen oficial alextselegidis/easyappointments:1.6.1
# (php:8.5-apache), pero construida desde el código fuente de este repositorio.
#
# Build:
#   docker build -t easyappointments-barberia:1.6.1 .
# -----------------------------------------------------------------------------

# -----------------------------------------------------------------------------
# Stage 1: compilación de assets frontend (node + gulp)
# -----------------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY gulpfile.js babel.config.json .prettierrc.json ./
COPY assets ./assets

RUN npx gulp compile

# -----------------------------------------------------------------------------
# Stage 2: imagen final (PHP 8.5 + Apache)
# -----------------------------------------------------------------------------
FROM php:8.5-apache

# Extensiones PHP y certificados CA (misma receta que la imagen oficial 1.6.1)
RUN apt-get update \
    && apt-get install -y --no-install-recommends libfreetype-dev libjpeg62-turbo-dev libpng-dev unzip wget \
    && curl -sSL https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions -o - | sh -s \
        curl gd intl ldap mbstring mysqli xdebug odbc pdo pdo_mysql xml zip exif gettext bcmath csv event imap inotify mcrypt redis \
    && docker-php-ext-enable xdebug \
    && wget -qO /usr/local/share/ca-certificates/isrg-root-yr.crt https://letsencrypt.org/certs/gen-y/root-yr.pem \
    && wget -qO /usr/local/share/ca-certificates/isrg-root-ye.crt https://letsencrypt.org/certs/gen-y/root-ye.pem \
    && update-ca-certificates \
    && apt-get -y autoremove \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/* /var/tmp/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Valores por defecto de configuración (mismos que la imagen oficial)
ENV BASE_URL=http://localhost \
    LANGUAGE=english \
    DEBUG_MODE=FALSE \
    DB_HOST=db \
    DB_NAME=easyappointments \
    DB_USERNAME=root \
    DB_PASSWORD=secret \
    GOOGLE_SYNC_FEATURE=FALSE \
    GOOGLE_PRODUCT_NAME= \
    GOOGLE_CLIENT_ID= \
    GOOGLE_CLIENT_SECRET= \
    GOOGLE_API_KEY= \
    MAIL_PROTOCOL=mail \
    MAIL_SMTP_DEBUG=0 \
    MAIL_SMTP_AUTH=0 \
    MAIL_SMTP_HOST= \
    MAIL_SMTP_USER= \
    MAIL_SMTP_PASS= \
    MAIL_SMTP_CRYPTO=tls \
    MAIL_SMTP_PORT=587 \
    MAIL_FROM_ADDRESS= \
    MAIL_FROM_NAME= \
    MAIL_REPLY_TO_ADDRESS=

# Dependencias PHP
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-dev --optimize-autoloader \
    && composer run cleanup-vendor

# Código fuente de la aplicación
COPY application ./application
COPY system ./system
COPY --from=assets /app/assets ./assets
COPY storage ./storage
COPY index.php config-sample.php CHANGELOG.md README.md LICENSE ./

# Configuración de runtime (entrypoint + overrides de PHP)
COPY docker/apache/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY docker/apache/99-overrides.ini /usr/local/etc/php/conf.d/99-overrides.ini

RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

ENTRYPOINT ["docker-entrypoint.sh"]
