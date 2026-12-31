#!/bin/sh
# Birinchi ishga tushishda: sirlar, baza, demo ma'lumot va admin yaratiladi. Keyingi safar o'zgarmaydi.
set -e
rnd() { php -r 'echo bin2hex(random_bytes((int)$argv[1]));' "$1"; }
if [ ! -f /data/secrets ]; then printf 'INTERNAL_SECRET=%s\nAPP_KEY=%s\n' "$(rnd 32)" "$(rnd 32)" > /data/secrets; fi
# Manzil har safar yangidan yoziladi: YOGO_HOST o'zgargan bo'lishi mumkin
{ cat /data/secrets; echo "APP_ENV=dev
APP_URL=http://$YOGO_HOST:8080
DB_DSN=mysql:host=db;port=3306;dbname=yogo;charset=utf8mb4
DB_USER=root
DB_PASS=
STORAGE_DIR=/data/files
RT_INTERNAL=http://go:8090
RT_PUBLIC=http://$YOGO_HOST:8090
GO_DB_DSN=root@tcp(db:3306)/yogo?parseTime=true
GO_LISTEN=0.0.0.0:8090
GO_PHP=http://web:8080"; } > /data/env.new
mkdir -p /data/files
export YOGO_ENV=/data/env.new
php /app/web/cli.php install
if [ ! -f /data/admin.txt ]; then
  php /app/web/cli.php demo
  P=$(rnd 6); OWNER_PASSWORD=$P php /app/web/cli.php owner admin@yogo.test Admin
  printf 'Email: admin@yogo.test\nParol: %s\n' "$P" > /data/admin.txt
fi
mv /data/env.new /data/env
export YOGO_ENV=/data/env
echo "Sayt: http://$YOGO_HOST:8080   Haydovchi: /drive   Boshqaruv: /admin"
cat /data/admin.txt
cd /app/web/public
exec env PHP_CLI_SERVER_WORKERS=6 php -S 0.0.0.0:8080 index.php
