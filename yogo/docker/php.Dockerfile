# Lokal ishga tushirish uchun (serverda PHP-FPM + nginx ishlating, README ga qarang)
FROM ubuntu:24.04
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates php8.3-cli php8.3-mysql php8.3-pgsql php8.3-gd php8.3-curl php8.3-mbstring && rm -rf /var/lib/apt/lists/*
RUN printf 'upload_max_filesize=12M\npost_max_size=14M\n' > /etc/php/8.3/cli/conf.d/99-yogo.ini
COPY sql /app/sql
COPY web /app/web
COPY docker/start.sh /start.sh
CMD ["sh", "/start.sh"]
