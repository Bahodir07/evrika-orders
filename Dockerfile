# PHP 8.3 CLI: и веб (artisan serve), и воркер (queue:work) — оба CLI-команды
FROM php:8.4-cli

# Системные зависимости:
# libpq-dev — нужна для компиляции драйвера PostgreSQL
# git, unzip — нужны Composer'у для установки пакетов
RUN apt-get update && apt-get install -y \
    libpq-dev git unzip \
    && rm -rf /var/lib/apt/lists/*

# pdo_pgsql — драйвер PostgreSQL для Laravel.
# pdo — базовый слой. Без libpq-dev выше этот шаг упадёт.
RUN docker-php-ext-install pdo pdo_pgsql

# Composer берём готовым из официального образа — не ставим вручную
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www