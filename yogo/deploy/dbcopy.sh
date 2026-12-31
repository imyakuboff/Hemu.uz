#!/bin/bash
# Yogo bazasi: asosiysi shu serverda (baza "yogo"), Supabase — kunlik nusxa. Boshqa bazalarga tegmaydi.
#   dbcopy.sh pull  — Supabase'dan shu serverga (birinchi ko'chirish)
#   dbcopy.sh push  — shu serverdan Supabase'ga va /var/lib/yogo/backup ga (har kecha cron)
set -Eeuo pipefail
R=/opt/yogo; B=${YOGO_BACKUP:-/var/lib/yogo/backup}
L=${YOGO_LOCAL:-sudo -u postgres psql -d yogo}; DUMP=${YOGO_DUMP:-sudo -u postgres pg_dump -d yogo}
cd /; exec 9>"${YOGO_LOCK:-/run/yogo-db.lock}"; flock -n 9 || { echo "boshqa nusxalash ketyapti"; exit 1; }
if [ -z "${YOGO_LOCAL:-}" ]; then
  # Supabase manzili /opt/yogo/db.env dan; parol buyruq qatorida ko'rinmaydi
  v() { sed -n "s/^$1=//p" $R/db.env; }
  PGHOST=$(v DB_DSN | sed -E 's/.*host=([^;]+).*/\1/'); PGPORT=5432; PGDATABASE=$(v DB_DSN | sed -E 's/.*dbname=([^;]+).*/\1/'); PGUSER=$(v DB_USER); PGPASSWORD=$(v DB_PASS); PGSSLMODE=require; PGCONNECT_TIMEOUT=15
  export PGHOST PGPORT PGDATABASE PGUSER PGPASSWORD PGSSLMODE PGCONNECT_TIMEOUT
fi
far() { psql -X -v ON_ERROR_STOP=1 "$@"; }
near() { $L -X -v ON_ERROR_STOP=1 "$@"; }
tables() { "$1" -Atqc "SELECT tablename FROM pg_tables WHERE schemaname='yogo' ORDER BY 1"; }
counts() { "$1" -Atqc "$(tables "$1" | sed "s/.*/SELECT '&',count(*) FROM yogo.\"&\"/" | paste -sd'~' | sed 's/~/ UNION ALL /g') ORDER BY 1"; }
[ "$(tables near)" = "$(tables far)" ] || { echo "jadvallar ro'yxati bir xil emas"; exit 1; }
T=$(tables near); ALL=$(printf 'yogo."%s",' $T); ALL=${ALL%,}

case "${1:-}" in
pull)
  tmp=$(mktemp -d); trap 'rm -rf "${tmp:?}"' EXIT
  for t in $T; do
    c=$(far -Atqc "SELECT string_agg(quote_ident(column_name),',' ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema='yogo' AND table_name='$t'")
    echo "$c" > "$tmp/$t.cols"
  done
  { echo 'BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;'; for t in $T; do echo "\\copy (SELECT $(cat "$tmp/$t.cols") FROM yogo.\"$t\") TO '$tmp/$t.data'"; done; echo 'COMMIT;'; } | far -q
  { echo "BEGIN; TRUNCATE $ALL;"; for t in $T; do echo "COPY yogo.\"$t\" ($(cat "$tmp/$t.cols")) FROM stdin;"; cat "$tmp/$t.data"; echo '\.'; done
    echo "SELECT setval(s, coalesce(m,0)+1, false) FROM (VALUES (NULL::text,NULL::bigint)"
    for t in $(near -Atqc "SELECT table_name FROM information_schema.columns WHERE table_schema='yogo' AND column_name='id' AND is_identity='YES'"); do echo ",(pg_get_serial_sequence('yogo.\"$t\"','id'),(SELECT max(id)::bigint FROM yogo.\"$t\"))"; done
    echo ") x(s,m) WHERE s IS NOT NULL;"; echo 'COMMIT;'; } | near -q >/dev/null ;;
push)
  # Asosiy baza bo'sh qolgan bo'lsa, nusxa ustidan yozilmaydi
  [ "$(near -Atqc "SELECT count(*) FROM yogo.users WHERE role='staff'")" -gt 0 ] || { echo "asosiy baza bo'sh, nusxa yangilanmadi"; exit 1; }
  install -d -m 700 "$B"; f=$B/yogo-$(date +%F).dump; (umask 077; $DUMP -Fc > "$f.new"); mv "$f.new" "$f"
  find "$B" -name 'yogo-*.dump' -mtime +14 -delete
  { echo "BEGIN; TRUNCATE $ALL;"; $DUMP --data-only --schema=yogo; echo 'COMMIT;'; } | far -q >/dev/null ;;
*) echo "pull | push"; exit 1 ;;
esac
a=$(counts near); b=$(counts far)
[ "$a" = "$b" ] && echo "bir xil: $(echo "$a" | wc -l) jadval, $(echo "$a" | awk -F'|' '{s+=$2} END{print s}') qator" || { echo "FARQ BOR:"; diff <(echo "$a") <(echo "$b") || true; [ "$1" = push ] || exit 1; }
