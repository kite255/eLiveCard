FROM php:8.2-apache

WORKDIR /var/www/html

# Increase PHP memory for bulk card ZIP downloads
RUN printf "memory_limit=512M\n" > /usr/local/etc/php/conf.d/zz-memory-limit.ini

# Allow the application to enforce its own 5 MB image validation limit.
RUN printf "upload_max_filesize=10M\npost_max_size=16M\nmax_input_time=180\n" > /usr/local/etc/php/conf.d/zz-upload-limits.ini

RUN apt-get update && apt-get install -y --no-install-recommends \
    gosu \
    git \
    unzip \
    curl \
    zip \
    ca-certificates \
    libpq-dev \
    libzip-dev \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libmagickwand-dev \
    imagemagick \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j1 \
        pdo \
        pdo_pgsql \
        zip \
        intl \
        gd \
        exif \
        bcmath \
        pcntl \
    && pecl install imagick redis-6.1.0 \
    && docker-php-ext-enable imagick redis \
    && php -r 'foreach (["pcntl", "redis"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: $ext\n"); exit(1); } }' \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear ~/.pearrc

RUN a2enmod rewrite headers \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!/var/www/html/public!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY . .

RUN composer config --global github-protocols https \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && composer clear-cache

RUN if [ -f package.json ]; then \
        if [ -f package-lock.json ]; then npm ci; else npm install; fi; \
        npm run build; \
        npm cache clean --force; \
    fi

RUN mkdir -p \
    storage/logs \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/app/public \
    storage/app/livewire-tmp \
    storage/app/imports \
    bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY docker/elive-entrypoint /usr/local/bin/elive-entrypoint
COPY docker/elive-worker-entrypoint /usr/local/bin/elive-worker-entrypoint
COPY docker/elive-prepare-storage /usr/local/bin/elive-prepare-storage
RUN chmod +x /usr/local/bin/elive-entrypoint /usr/local/bin/elive-worker-entrypoint /usr/local/bin/elive-prepare-storage \
    && gosu www-data id

EXPOSE 80

CMD ["/usr/local/bin/elive-entrypoint"]