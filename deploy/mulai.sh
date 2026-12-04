#!/bin/sh
# Titik mulai container Vercel: siapkan database (migrasi dan data awal), lalu jalankan FrankenPHP.
php /app/artisan hilwa:siapkan-database --no-interaction || true
exec frankenphp run --config /etc/frankenphp/Caddyfile
