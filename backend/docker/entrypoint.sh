#!/bin/sh
set -eu

DB_PATH="${DB_PATH:-/var/lib/crud-pessoas/pessoas.sqlite}"
DB_DIR="$(dirname "$DB_PATH")"

mkdir -p "$DB_DIR"
touch "$DB_PATH"
chown -R www-data:www-data "$DB_DIR"

# Cria as tabelas caso ainda não existam (idempotente).
php /var/www/html/bin/init-db.php

# O Apache roda como www-data, então garante escrita no arquivo do SQLite.
chown -R www-data:www-data "$DB_DIR"

exec docker-php-entrypoint apache2-foreground
