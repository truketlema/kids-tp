FROM dunglas/frankenphp:1-php8.5-bookworm

# Install system dependencies
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        git \
    && rm -rf /var/lib/apt/lists/*

# Install required PHP extensions
RUN install-php-extensions \
    pdo_mysql \
    bcmath \
    intl \
    zip \
    opcache

# Install Composer
COPY --from=composer:2.9.5 /usr/bin/composer /usr/bin/composer

WORKDIR /app
ENV PORT=10000

# Copy Laravel application
COPY . .

# Reduce simultaneous Composer downloads
ENV COMPOSER_MAX_PARALLEL_HTTP=1 \
    COMPOSER_PROCESS_TIMEOUT=2000

# Install production dependencies
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader

# Enable PHP production configuration
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && { \
        echo 'opcache.enable=1'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.interned_strings_buffer=16'; \
        echo 'opcache.max_accelerated_files=20000'; \
        echo 'opcache.validate_timestamps=0'; \
        echo 'opcache.jit=1255'; \
        echo 'opcache.jit_buffer_size=64M'; \
    } > /usr/local/etc/php/conf.d/opcache-kids-tp.ini

ENV CACHE_STORE=file \
    SESSION_DRIVER=file

# Official FrankenPHP sets cap_net_bind_service on the binary. Render drops
# container capabilities, so exec then fails with "Operation not permitted".
# The API listens on Render's unprivileged $PORT, so the capability is unused.
RUN setcap -r /usr/local/bin/frankenphp

# Set Laravel writable directories
RUN chown -R www-data:www-data storage bootstrap/cache

EXPOSE 10000

CMD ["sh", "-c", "php artisan optimize && exec frankenphp run --config /app/Caddyfile"]