#!/bin/bash
# Yogo'ni serverga o'rnatadi yoki yangilaydi: /opt/yogo. Boshqa loyihalarga tegmaydi.
# Kirish: /root/yogo-new.tgz (kod), /root/yogo-db.env (baza, ixtiyoriy). Baza hali berilmagan bo'lsa, faqat domen va sertifikat ulanadi.
set -Eeuo pipefail
D=${DOMAIN:?}; R=/opt/yogo; V=/var/lib/yogo; N=/etc/nginx; C=$N/sites-available/yogo.conf; CERT=/etc/letsencrypt/live/$D; W=$V/acme
say() { echo "== $*"; }
trap 'echo "XATO: qator $LINENO"' ERR
trap 'rm -f /tmp/yogo-db.log /root/yogo-new.tgz /root/yogo-db.env /root/yogo-admin /root/yogo-mail.env /root/yogo-admin-new' EXIT

say "Kod"
id yogo >/dev/null 2>&1 || useradd --system --home-dir $V --shell /usr/sbin/nologin yogo
install -d -m 755 $R $V $W; install -d -o yogo -g yogo -m 750 $V/files
rm -rf /opt/yogo/new; mkdir $R/new; tar xzf /root/yogo-new.tgz -C $R/new --no-same-owner; chmod -R u=rwX,go=rX /opt/yogo/new
[ -f $R/new/web/public/index.php ] && [ -f $R/new/bin/yogo-realtime ]
[ -f $R/secrets ] || (umask 077; printf 'INTERNAL_SECRET=%s\nAPP_KEY=%s\n' "$(openssl rand -hex 32)" "$(openssl rand -hex 32)" > $R/secrets)
if [ -s /root/yogo-db.env ]; then install -m 600 /root/yogo-db.env $R/db.env; fi
if [ -s /root/yogo-mail.env ]; then install -m 600 /root/yogo-mail.env $R/mail.env; fi

reload() { nginx -t 2>/tmp/yogo-nginx.log || { sed 's/^/  /' /tmp/yogo-nginx.log; return 1; }; systemctl reload nginx; }
# Eski sozlama saqlanadi; yangisi xato bo'lsa qaytariladi
site() {
  if [ -f $C ]; then cp $C $C.old; else rm -f /etc/nginx/sites-available/yogo.conf.old; fi
  local blocked=0; if [ -L $N/sites-enabled/gethelp-blocked.conf ]; then blocked=1; fi
  cat > $C; chmod 644 $C; ln -sfn $C $N/sites-enabled/yogo.conf; rm -f /etc/nginx/sites-enabled/gethelp-blocked.conf
  if ! reload; then
    if [ -f $C.old ]; then mv $C.old $C; else rm -f /etc/nginx/sites-available/yogo.conf /etc/nginx/sites-enabled/yogo.conf; fi
    if [ $blocked = 1 ]; then ln -sfn $N/sites-available/gethelp-blocked.conf $N/sites-enabled/gethelp-blocked.conf; fi
    reload; echo "nginx sozlamasi xato, eskisi qaytarildi"; exit 1
  fi
}
http() { cat <<NGX
server {
    listen 80; listen [::]:80;
    server_name $D www.$D;
    location /.well-known/acme-challenge/ { root $W; }
    location / { return 301 https://$D\$request_uri; }
}
NGX
}
ssl() { cat <<NGX
    listen 443 ssl; listen [::]:443 ssl;
    ssl_certificate $CERT/fullchain.pem;
    ssl_certificate_key $CERT/privkey.pem;
NGX
}

say "Sertifikat"
if [ ! -f $CERT/fullchain.pem ]; then
  site <<NGX
$(http)
server { listen 443 ssl; listen [::]:443 ssl; server_name $D www.$D; ssl_reject_handshake on; }
NGX
  certbot certonly --webroot -w $W -d $D -d www.$D --non-interactive --agree-tos --register-unsafely-without-email --deploy-hook 'systemctl reload nginx' >/tmp/yogo-cert.log 2>&1 || { grep -iE 'detail|error|problem' /tmp/yogo-cert.log | sed -E 's/([0-9]{1,3}\.){3}[0-9]{1,3}/IP/g' | head -5; exit 1; }
fi
echo "sertifikat: $(openssl x509 -enddate -noout -in $CERT/fullchain.pem)"

if [ ! -s $R/db.env ]; then
  site <<NGX
$(http)
server {
$(ssl)
    server_name $D www.$D;
    default_type text/html; charset utf-8;
    location / { return 503 "<!doctype html><title>Yogo</title><p>Yogo tez orada ishga tushadi.</p>"; }
}
NGX
  rm -rf /opt/yogo/new; sleep 2
  echo "https://$D → $(curl -s -o /dev/null -w '%{http_code}' --max-time 10 "https://$D/" || true)"
  echo "BAZA KUTILMOQDA: $D ulandi, hozircha kutish sahifasi chiqadi"; exit 0
fi

say "Sozlama va baza"
{ cat $R/secrets $R/db.env; if [ -s $R/mail.env ]; then cat $R/mail.env; fi; cat <<ENV
APP_ENV=prod
APP_URL=https://$D
STORAGE_DIR=$V/files
RT_INTERNAL=http://127.0.0.1:4721
RT_PUBLIC=https://$D/rt
GO_LISTEN=127.0.0.1:4721
GO_PHP=http://127.0.0.1:4720
GO_DB_MAX=5
MAIL_FROM=Yogo <kod@$D>
ENV
} > $R/env.new
chown root:yogo $R/env.new; chmod 640 $R/env.new
# Parol buyruq qatorida ko'rinmasin: muhit orqali beriladi
cli() { YOGO_ENV=$R/env.new sudo -u yogo --preserve-env=YOGO_ENV,OWNER_PASSWORD php8.3 $R/new/web/cli.php "$@"; }
if ! cli install >/tmp/yogo-db.log 2>&1; then
  if grep -q 'password authentication failed' /tmp/yogo-db.log; then echo "::error::Baza paroli noto'g'ri"; else grep -oE '(SQLSTATE|FATAL|Fatal)[^"]{0,160}' /tmp/yogo-db.log | head -3; fi
  exit 1
fi
if [ -s /root/yogo-admin ]; then
  export OWNER_PASSWORD; OWNER_PASSWORD=$(cat /root/yogo-admin)
  cli owner "admin@$D" Ega 2>&1 | grep -E 'Ega yaratildi|Parol' || echo "ega avvaldan bor"
  unset OWNER_PASSWORD
fi
# YOGO_ADMIN_PASSWORD yangi bo'lsagina parol almashadi: panelda keyin o'zgartirilgan parol har yuklashda bekor bo'lmaydi
if [ -s /root/yogo-admin-new ]; then
  H=$( { cat $R/secrets /root/yogo-admin-new; } | sha256sum | cut -d' ' -f1)
  if [ "$H" != "$(cat $R/admin-mark 2>/dev/null || true)" ]; then
    export OWNER_PASSWORD; OWNER_PASSWORD=$(cat /root/yogo-admin-new)
    cli password "admin@$D" || { echo "::error::Admin paroli almashmadi (kamida 10 belgi bo'lsin)"; exit 1; }
    unset OWNER_PASSWORD; (umask 077; echo "$H" > $R/admin-mark)
  fi
fi

say "Ishga tushirish"
mv $R/env.new $R/.env
rm -rf /opt/yogo/old; mkdir /opt/yogo/old
for x in web sql bin; do if [ -d $R/$x ]; then mv $R/$x $R/old/; fi; mv $R/new/$x $R/; done
# Supabase session pooler ulanishlari cheklangan: PHP 8 + Go 5
cat > /etc/php/8.3/fpm/pool.d/yogo.conf <<'FPM'
[yogo]
user = yogo
group = yogo
listen = /run/php/yogo.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 8
pm.process_idle_timeout = 60s
pm.max_requests = 500
request_terminate_timeout = 60s
catch_workers_output = yes
php_admin_value[upload_max_filesize] = 12M
php_admin_value[post_max_size] = 14M
php_admin_value[error_log] = /var/lib/yogo/files/php-error.log
php_admin_flag[log_errors] = on
FPM
php-fpm8.3 -t 2>/tmp/yogo-fpm.log || { rm -f /etc/php/8.3/fpm/pool.d/yogo.conf; cat /tmp/yogo-fpm.log; exit 1; }
systemctl reload php8.3-fpm
cat > /etc/systemd/system/yogo-realtime.service <<UNIT
[Unit]
Description=Yogo real vaqt (Go)
After=network-online.target
Wants=network-online.target

[Service]
User=yogo
Environment=YOGO_ENV=$R/.env
ExecStart=$R/bin/yogo-realtime
Restart=always
RestartSec=3
NoNewPrivileges=yes
ProtectSystem=strict
ProtectHome=yes
PrivateTmp=yes

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload; systemctl enable -q yogo-realtime; systemctl restart yogo-realtime
app() { cat <<NGX
    root $R/web/public;
    client_max_body_size 14m;
    location /assets/ { expires 1h; try_files \$uri =404; }
    location / { include fastcgi_params; fastcgi_param SCRIPT_FILENAME \$document_root/index.php; fastcgi_pass unix:/run/php/yogo.sock; fastcgi_read_timeout 60s; }
NGX
}
site <<NGX
$(http)
server {
$(ssl)
    server_name www.$D;
    return 301 https://$D\$request_uri;
}
server {
$(ssl)
    server_name $D;
    server_tokens off;
    gzip on; gzip_types text/css application/javascript application/json image/svg+xml;
    location /rt/internal/ { return 404; }
    location /rt/ { proxy_pass http://127.0.0.1:4721/; proxy_buffering off; proxy_read_timeout 1h; proxy_http_version 1.1; proxy_set_header Connection ""; }
$(app)
}
# Go xizmati PHP'ga shu ichki manzil orqali murojaat qiladi
server {
    listen 127.0.0.1:4720;
    server_name _;
$(app)
}
NGX

say "Tekshiruv"
sleep 3; ok=1
for p in / /admin /drive /rt/health /assets/app.css; do c=$(curl -s -o /dev/null -w '%{http_code} %{time_total}s' --max-time 20 "https://$D$p" || true); echo "$p → $c"; case "$c" in "200 "*) ;; *) ok=0;; esac; done
echo "go: $(systemctl is-active yogo-realtime || true)"
if [ $ok = 0 ] || ! systemctl is-active -q yogo-realtime; then
  { journalctl -u yogo-realtime -n 5 --no-pager -o cat; tail -n 5 $V/files/php-error.log 2>/dev/null; } | cut -c1-300 | sed -E 's/postgres[.:][^ ]*/BAZA/g'; exit 1
fi
echo "TAYYOR: https://$D"
