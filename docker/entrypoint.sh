#!/bin/sh
set -e

# ставим зависимости, если vendor нет (в репозиторий его не кладём)
if [ ! -d "vendor" ]; then
    composer install --no-interaction --prefer-dist
fi

# генерим ключ приложения, если пустой
php artisan key:generate --force

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    # миграции и сиды накатывает только основной контейнер app. Заодно migrate
    # работает как проверка готовности БД: depends_on ждёт лишь старта контейнера
    # с Postgres, а не того, что он реально начал принимать соединения.
    until php artisan migrate --force; do
        echo "Жду базу данных..."
        sleep 2
    done

    php artisan db:seed --force
else
    # остальные контейнеры (воркер) не должны гоняться с app за миграции —
    # просто ждём, пока появится схема
    until php artisan migrate:status >/dev/null 2>&1; do
        echo "Жду, пока накатятся миграции..."
        sleep 2
    done
fi

# запускаем то, что передали как команду (веб-сервер или воркер)
exec "$@"
