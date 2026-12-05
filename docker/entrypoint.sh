#!/bin/sh
set -e
cd /var/www/html

# .env: dùng file có sẵn hoặc tạo từ .env.example (biến môi trường của compose luôn được ưu tiên hơn .env)
[ -f .env ] || cp .env.example .env

# Dữ liệu cần giữ lại khi tạo lại container nằm ở DATA_DIR (volume):
#   - file SQLite   (DB_DATABASE trong docker-compose.yml)
#   - APP_KEY       (để phiên đăng nhập / cookie không bị mất mỗi lần khởi động lại)
DATA_DIR="${DATA_DIR:-/data}"
DB_FILE="${DB_DATABASE:-database/database.sqlite}"
mkdir -p "$DATA_DIR" "$(dirname "$DB_FILE")" \
    storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs
[ -f "$DB_FILE" ] || touch "$DB_FILE"

# APP_KEY: lấy từ biến môi trường, nếu không có thì tạo một lần rồi lưu vào volume
if [ -z "${APP_KEY:-}" ]; then
    if [ ! -s "$DATA_DIR/app.key" ]; then
        php artisan key:generate --show --no-ansi > "$DATA_DIR/app.key"
        chmod 600 "$DATA_DIR/app.key"
    fi
    APP_KEY="$(cat "$DATA_DIR/app.key")"
    export APP_KEY
fi

chown -R www-data:www-data storage bootstrap/cache "$DATA_DIR" "$(dirname "$DB_FILE")"

# Chỉ container "app" chạy migrate / storage:link / nạp dữ liệu demo (container reverb đặt RUN_MIGRATIONS=false)
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
    php artisan storage:link --force || true

    # Nạp tài khoản + dữ liệu demo cho giảng viên đúng một lần (tắt bằng SEED_DEMO=false)
    if [ "${SEED_DEMO:-true}" = "true" ] && [ ! -f "$DATA_DIR/.seeded" ]; then
        if php artisan db:seed --force; then
            touch "$DATA_DIR/.seeded"
        else
            echo "WARNING: demo data seeding failed; the app will still start." >&2
        fi
    fi

    # Artisan chạy bằng root có thể tạo file log/cache: trả quyền lại cho Apache (www-data)
    chown -R www-data:www-data storage bootstrap/cache "$DATA_DIR" "$(dirname "$DB_FILE")"
fi

exec "$@"
