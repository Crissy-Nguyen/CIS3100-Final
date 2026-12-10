
# ==========================================
# STAGE 1: BUILD PHP DEPENDENCIES
# ==========================================

FROM php:8.3-cli-bookworm AS build

# Install PostgreSQL development libraries
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    unzip \
    git \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Copy Composer from the official Composer image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Copy Composer dependency files
COPY composer.json composer.lock ./

# Install production dependencies
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --optimize-autoloader


# ==========================================
# STAGE 2: PRODUCTION RUNTIME
# ==========================================

FROM php:8.3-apache-bookworm AS runtime

# Configure PHP file upload limits
RUN printf "upload_max_filesize = 20M\npost_max_size = 25M\n" \
    > /usr/local/etc/php/conf.d/uploads.ini

# Install PostgreSQL libraries and PHP extension
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Configure Apache
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri \
    's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/000-default.conf \
    && sed -i 's/Listen 80/Listen 8080/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:8080>/' \
    /etc/apache2/sites-available/000-default.conf \
    && a2enmod rewrite

# Create a non-root application user
RUN useradd -m -u 1000 appuser

# Configure Apache to run as appuser
RUN sed -ri \
    's/^export APACHE_RUN_USER=.*/export APACHE_RUN_USER=appuser/; \
     s/^export APACHE_RUN_GROUP=.*/export APACHE_RUN_GROUP=appuser/' \
    /etc/apache2/envvars

# Prepare writable directories
RUN mkdir -p \
    /var/run/apache2 \
    /var/lock/apache2 \
    /var/www/html/storage/uploads \
    && chown -R appuser:appuser \
    /var/run/apache2 \
    /var/lock/apache2 \
    /var/log/apache2 \
    /var/www/html

WORKDIR /var/www/html

# Copy Composer dependencies from Stage 1
COPY --chown=appuser:appuser \
    --from=build /app/vendor ./vendor

# Copy application source files
COPY --chown=appuser:appuser ./shared ./shared
COPY --chown=appuser:appuser ./public ./public
COPY --chown=appuser:appuser ./worker ./worker

# Run Apache without root privileges
USER appuser

# Cloud Run expects the application to listen on port 8080
EXPOSE 8080

CMD ["apache2-foreground"]
