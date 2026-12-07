#!/usr/bin/env bash
# Shaxsiy WireGuard VPN serveri (Ubuntu 22.04/24.04, Debian 12).
#
#   sudo bash wg-setup.sh                 # serverni o'rnatish + birinchi mijoz "phone"
#   sudo bash wg-setup.sh add laptop      # yangi mijoz qo'shish
#   sudo bash wg-setup.sh list            # mijozlar ro'yxati
#   sudo bash wg-setup.sh remove laptop   # mijozni o'chirish
set -euo pipefail

WG_DIR=/etc/wireguard
WG_IF=wg0
WG_PORT="${WG_PORT:-51820}"
WG_NET=10.8.0            # VPN ichki tarmog'i: 10.8.0.0/24
DNS="${WG_DNS:-1.1.1.1, 8.8.8.8}"
CLIENTS_DIR="$WG_DIR/clients"

die() { echo "Xato: $*" >&2; exit 1; }
[[ $EUID -eq 0 ]] || die "root sifatida ishga tushiring (sudo)."

public_ip() {
  curl -4 -fsS --max-time 5 https://api.ipify.org 2>/dev/null \
    || ip -4 route get 1.1.1.1 | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}'
}

install_server() {
  if [[ -f "$WG_DIR/$WG_IF.conf" ]]; then
    echo "Server allaqachon o'rnatilgan. Mijoz qo'shish: $0 add <nom>"; return
  fi
  echo ">> Paketlar o'rnatilmoqda..."
  apt-get update -qq
  DEBIAN_FRONTEND=noninteractive apt-get install -y -qq wireguard qrencode iptables curl

  local ext_if; ext_if=$(ip -4 route show default | awk '{print $5; exit}')
  [[ -n "$ext_if" ]] || die "Tashqi tarmoq interfeysi topilmadi."

  mkdir -p "$CLIENTS_DIR"; chmod 700 "$WG_DIR"
  umask 077
  wg genkey | tee "$WG_DIR/server.key" | wg pubkey > "$WG_DIR/server.pub"
  public_ip > "$WG_DIR/endpoint"

  cat > "$WG_DIR/$WG_IF.conf" <<EOF
[Interface]
Address = $WG_NET.1/24
ListenPort = $WG_PORT
PrivateKey = $(cat "$WG_DIR/server.key")
PostUp   = iptables -A FORWARD -i %i -j ACCEPT; iptables -A FORWARD -o %i -j ACCEPT; iptables -t nat -A POSTROUTING -o $ext_if -j MASQUERADE
PostDown = iptables -D FORWARD -i %i -j ACCEPT; iptables -D FORWARD -o %i -j ACCEPT; iptables -t nat -D POSTROUTING -o $ext_if -j MASQUERADE
EOF

  echo "net.ipv4.ip_forward=1" > /etc/sysctl.d/99-wireguard.conf
  sysctl -q -p /etc/sysctl.d/99-wireguard.conf

  if command -v ufw >/dev/null && ufw status | grep -q active; then
    ufw allow "$WG_PORT/udp" >/dev/null
  fi

  systemctl enable --now "wg-quick@$WG_IF" >/dev/null
  echo ">> Server ishga tushdi: $(cat "$WG_DIR/endpoint"):$WG_PORT/udp"
  add_client phone
}

next_ip() {
  local i
  for i in $(seq 2 254); do
    grep -q "AllowedIPs = $WG_NET.$i/32" "$WG_DIR/$WG_IF.conf" || { echo "$WG_NET.$i"; return; }
  done
  die "Bo'sh IP qolmadi."
}

add_client() {
  local name="${1:-}"
  [[ "$name" =~ ^[a-zA-Z0-9_-]+$ ]] || die "Mijoz nomi faqat harf, raqam, - va _ bo'lsin."
  [[ -f "$WG_DIR/$WG_IF.conf" ]] || die "Avval serverni o'rnating: sudo bash $0"
  [[ ! -f "$CLIENTS_DIR/$name.conf" ]] || die "'$name' allaqachon bor."

  umask 077
  local key pub psk ip
  key=$(wg genkey); pub=$(echo "$key" | wg pubkey); psk=$(wg genpsk); ip=$(next_ip)

  cat >> "$WG_DIR/$WG_IF.conf" <<EOF

# client: $name
[Peer]
PublicKey = $pub
PresharedKey = $psk
AllowedIPs = $ip/32
EOF

  cat > "$CLIENTS_DIR/$name.conf" <<EOF
[Interface]
PrivateKey = $key
Address = $ip/24
DNS = $DNS

[Peer]
PublicKey = $(cat "$WG_DIR/server.pub")
PresharedKey = $psk
Endpoint = $(cat "$WG_DIR/endpoint"):$WG_PORT
AllowedIPs = 0.0.0.0/0
PersistentKeepalive = 25
EOF

  wg syncconf "$WG_IF" <(wg-quick strip "$WG_IF")
  echo ">> Mijoz '$name' qo'shildi ($ip). Fayl: $CLIENTS_DIR/$name.conf"
  echo ">> Telefondagi WireGuard ilovasida '+' -> 'QR kodni skanerlash':"
  qrencode -t ansiutf8 < "$CLIENTS_DIR/$name.conf"
}

remove_client() {
  local name="${1:-}"
  [[ -f "$CLIENTS_DIR/$name.conf" ]] || die "'$name' topilmadi."
  # "# client: name" dan keyingi bo'sh qatorgacha bo'lgan blokni o'chiramiz
  awk -v n="# client: $name" '
    $0==n {skip=1; next}
    skip && /^$/ {skip=0; next}
    !skip' "$WG_DIR/$WG_IF.conf" > "$WG_DIR/$WG_IF.conf.tmp"
  mv "$WG_DIR/$WG_IF.conf.tmp" "$WG_DIR/$WG_IF.conf"; chmod 600 "$WG_DIR/$WG_IF.conf"
  rm -f "$CLIENTS_DIR/$name.conf"
  wg syncconf "$WG_IF" <(wg-quick strip "$WG_IF")
  echo ">> '$name' o'chirildi."
}

case "${1:-install}" in
  install) install_server ;;
  add)     add_client "${2:-}" ;;
  remove)  remove_client "${2:-}" ;;
  list)    ls "$CLIENTS_DIR" 2>/dev/null | sed 's/\.conf$//'; echo; wg show "$WG_IF" ;;
  *)       die "Buyruqlar: install | add <nom> | remove <nom> | list" ;;
esac
