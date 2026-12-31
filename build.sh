#!/usr/bin/env bash
# ============================================================
# VOLARY — Build & deploy PRODUCTION (volary.co.id)
# ------------------------------------------------------------
# Runtime : PHP-FPM dijalankan & diawasi oleh PM2
# Proxy   : Apache2 (mod_proxy_fcgi) → PHP-FPM 127.0.0.1:$VOLARY_FPM_PORT
#
# Pemakaian (di server, sebagai user deploy — BUKAN root):
#   git pull && ./build.sh
#
# Konfigurasi rahasia dibaca dari file .env di folder ini (contoh: .env.example).
# ============================================================
set -euo pipefail

SRC_DIR="$(cd "$(dirname "$0")" && pwd)"
ENV_FILE="$SRC_DIR/.env"
DOMAIN="volary.co.id"
PM2_NAME="volary-php"
VHOST="/etc/apache2/sites-available/${DOMAIN}.conf"
CERT="/etc/letsencrypt/live/${DOMAIN}/fullchain.pem"

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m[PERINGATAN]\033[0m %s\n' "$*"; }
die()  { printf '\033[1;31m[GAGAL]\033[0m %s\n' "$*" >&2; exit 1; }

# KEY=VALUE per baris, tanpa eksekusi shell (aman untuk password berisi $ ` dll)
load_env() {
  local k v
  while IFS='=' read -r k v || [[ -n "$k" ]]; do
    k="${k//[[:space:]]/}"
    [[ "$k" =~ ^[A-Z_][A-Z0-9_]*$ ]] || continue
    v="${v%$'\r'}"
    if [[ "$v" =~ ^\"(.*)\"$ || "$v" =~ ^\'(.*)\'$ ]]; then v="${BASH_REMATCH[1]}"; fi
    export "$k=$v"
  done < "$1"
}

[[ $EUID -ne 0 ]] || die "Jangan jalankan sebagai root. Pakai user deploy (yang punya akses sudo)."

# ------------------------------------------------------------
step "1/9 Memuat konfigurasi ($ENV_FILE)"
[[ -r "$ENV_FILE" ]] || die "File env tidak ada. Jalankan: cp .env.example .env && chmod 600 .env, lalu isi."
[[ "$(stat -c '%a' "$ENV_FILE")" =~ ^[67]00$ ]] || warn "$ENV_FILE bisa dibaca user lain. Jalankan: chmod 600 $ENV_FILE"
load_env "$ENV_FILE"

APP_DIR="${VOLARY_APP_DIR:-/var/www/volary}"
DATA_DIR="${VOLARY_DATA_DIR:-/var/lib/volary}"
FPM_PORT="${VOLARY_FPM_PORT:-9071}"

for v in SMT_DB_HOST SMT_DB_NAME SMT_DB_USER SMT_DB_PASS \
         OSS_REGION OSS_BUCKET OSS_ACCESS_KEY_ID OSS_ACCESS_KEY_SECRET OSS_ENDPOINT OSS_PUBLIC_BASE_URL; do
  [[ -n "${!v:-}" ]] || die "$v wajib diisi di $ENV_FILE"
done
[[ "$OSS_PUBLIC_BASE_URL" == https://* ]] || die "OSS_PUBLIC_BASE_URL harus diawali https://"
if [[ -n "${SMT_DB_SSL_CA:-}" ]]; then
  [[ -r "$SMT_DB_SSL_CA" ]] || die "SMT_DB_SSL_CA=$SMT_DB_SSL_CA tidak bisa dibaca."
elif [[ ! "$SMT_DB_HOST" =~ ^(127\.0\.0\.1|localhost|::1)$ ]]; then
  warn "DB remote ($SMT_DB_HOST) tanpa SMT_DB_SSL_CA → koneksi DB TIDAK terenkripsi."
fi

# ------------------------------------------------------------
step "2/9 Cek kebutuhan server"
for c in php rsync node pm2 apache2ctl sudo curl; do
  command -v "$c" >/dev/null || die "'$c' belum terpasang."
done
php -r 'exit(PHP_VERSION_ID >= 70400 ? 0 : 1);' || die "Butuh PHP >= 7.4 (terpasang: $(php -r 'echo PHP_VERSION;'))."
PHPV="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
PHP_FPM_BIN="$(command -v "php-fpm$PHPV" || command -v php-fpm || ls "/usr/sbin/php-fpm$PHPV" 2>/dev/null || true)"
[[ -n "$PHP_FPM_BIN" ]] || die "php-fpm $PHPV tidak ditemukan. Install: sudo apt install php$PHPV-fpm"
for ext in pdo_mysql curl; do
  php -m | grep -qix "$ext" || die "Ekstensi PHP '$ext' belum aktif. Install: sudo apt install php$PHPV-mysql php$PHPV-curl"
done

# ------------------------------------------------------------
step "3/9 Lint kode"
for f in "$SRC_DIR"/api/*.php; do php -l "$f" >/dev/null || die "Syntax error: $f"; done
for f in "$SRC_DIR"/js/*.js;   do node --check "$f"    || die "Syntax error: $f"; done
echo "OK"

# ------------------------------------------------------------
step "4/9 Menyiapkan folder ($APP_DIR, $DATA_DIR)"
for d in "$APP_DIR" "$DATA_DIR"; do
  [[ -d "$d" && -w "$d" ]] || { sudo mkdir -p "$d" && sudo chown "$(id -un):$(id -gn)" "$d"; }
done
mkdir -p "$DATA_DIR"/{run,logs,sessions} "$APP_DIR/uploads"
chmod 700 "$DATA_DIR/sessions"
chmod 755 "$APP_DIR" "$APP_DIR/uploads"

# ------------------------------------------------------------
step "5/9 Menyalin file website ke $APP_DIR"
# Hanya file yang memang dilayani web. Dokumen, script & config deploy tidak ikut.
# uploads/* (gambar dari admin) tidak pernah dihapus/ditimpa.
rsync -a --delete --chmod=D755,F644 \
  --exclude='.git/' --exclude='.gitignore' --exclude='*.md' --exclude='*.sh' --exclude='*.sql' \
  --exclude='deploy/' --exclude='/ecosystem.config.js' --exclude='.env*' --exclude='*.local' --exclude='.well-known/' \
  --include='uploads/.htaccess' --exclude='uploads/*' \
  "$SRC_DIR"/ "$APP_DIR"/

# Cache-busting: ganti ?v=... di semua HTML agar browser memuat CSS/JS terbaru (audit M-5)
BUILD_ID="$(date +%Y%m%d%H%M%S)"
sed -i -E "s/\?v=[A-Za-z0-9]+/?v=${BUILD_ID}/g" "$APP_DIR"/*.html
echo "Build ID: $BUILD_ID"

# ------------------------------------------------------------
step "6/9 Konfigurasi PHP-FPM ($DATA_DIR/php-fpm.conf)"
{
  cat <<EOF
; DIBUAT OTOMATIS oleh build.sh — jangan diedit manual.
[global]
pid = $DATA_DIR/run/php-fpm.pid
error_log = $DATA_DIR/logs/php-fpm.log
daemonize = no

[volary]
listen = 127.0.0.1:$FPM_PORT
listen.allowed_clients = 127.0.0.1
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 4
pm.max_requests = 500
request_terminate_timeout = 60s
security.limit_extensions = .php
catch_workers_output = yes

php_admin_flag[display_errors] = off
php_admin_flag[log_errors] = on
php_admin_value[error_log] = $DATA_DIR/logs/php-error.log
php_admin_value[session.save_path] = $DATA_DIR/sessions
php_admin_value[post_max_size] = 16M
php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 30

; Variabel env aplikasi (nilai diambil dari environment proses PM2)
EOF
  for v in $(compgen -e | grep -E '^(SMT_DB_|OSS_)'); do echo "env[$v] = \$$v"; done
} > "$DATA_DIR/php-fpm.conf"
"$PHP_FPM_BIN" --test --fpm-config "$DATA_DIR/php-fpm.conf" 2>&1 | tail -n 1

# ------------------------------------------------------------
step "7/9 Setup / migrasi database (idempoten)"
# Membuat tabel bila belum ada & seed data awal sekali saja. Aman dijalankan berulang.
php "$APP_DIR/api/setup.php" || die "Setup database gagal (cek SMT_DB_* & akses dari server ini ke DB)."
[[ -z "${SMT_ADMIN_PASSWORD:-}" ]] || warn "SMT_ADMIN_PASSWORD (password asli) sudah tidak dipakai. HAPUS dari $ENV_FILE, pakai SMT_ADMIN_PASSWORD_HASH."

# ------------------------------------------------------------
step "8/9 Menjalankan PHP-FPM lewat PM2 ($PM2_NAME)"
unset SMT_ADMIN_PASSWORD SMT_ADMIN_PASSWORD_HASH   # tidak perlu ikut ke env/dump PM2
export PHP_FPM_BIN VOLARY_DATA_DIR="$DATA_DIR"
pm2 startOrReload "$SRC_DIR/ecosystem.config.js" --update-env
pm2 save >/dev/null
for _ in $(seq 1 20); do
  (exec 3<>"/dev/tcp/127.0.0.1/$FPM_PORT") 2>/dev/null && break
  sleep 0.5
done
(exec 3<>"/dev/tcp/127.0.0.1/$FPM_PORT") 2>/dev/null \
  || die "PHP-FPM tidak listen di 127.0.0.1:$FPM_PORT. Cek: pm2 logs $PM2_NAME dan $DATA_DIR/logs/php-fpm.log"
systemctl is-enabled --quiet "pm2-$(id -un)" 2>/dev/null \
  || warn "PM2 belum auto-start saat reboot. Jalankan sekali: pm2 startup  (lalu jalankan perintah sudo yang ditampilkan)"

# ------------------------------------------------------------
step "9/9 Apache reverse proxy ($VHOST)"
TMP_VHOST="$(mktemp)"
sed -e "s#__APP_DIR__#$APP_DIR#g" -e "s#__FPM_PORT__#$FPM_PORT#g" -e "s#__DOMAIN__#$DOMAIN#g" \
  "$SRC_DIR/deploy/apache/volary.co.id.conf" > "$TMP_VHOST"
if ! sudo cmp -s "$TMP_VHOST" "$VHOST"; then
  [[ -f "$VHOST" ]] && sudo cp "$VHOST" "$VHOST.bak"
  sudo install -m 644 "$TMP_VHOST" "$VHOST"
  echo "Vhost diperbarui."
fi
rm -f "$TMP_VHOST"
sudo a2enmod -q proxy proxy_fcgi headers rewrite expires ssl >/dev/null
sudo a2ensite -q "$DOMAIN" >/dev/null
if ! sudo apache2ctl configtest 2>&1 | grep -q 'Syntax OK'; then
  sudo apache2ctl configtest || true
  [[ -f "$VHOST.bak" ]] && sudo cp "$VHOST.bak" "$VHOST"
  die "Konfigurasi Apache error — vhost lama dikembalikan."
fi
sudo systemctl reload apache2   # reload graceful; juga memuat sertifikat baru bila ada

# Health check: halaman + API (sekaligus menguji koneksi DB) lewat Apache lokal
sleep 1
for path in / /api/content.php; do
  code="$(curl -sk -o /dev/null -w '%{http_code}' -L \
    --resolve "$DOMAIN:80:127.0.0.1" --resolve "$DOMAIN:443:127.0.0.1" "http://$DOMAIN$path" || true)"
  [[ "$code" == "200" ]] || die "Health check $path → HTTP $code. Cek: pm2 logs $PM2_NAME, $DATA_DIR/logs/, /var/log/apache2/"
  echo "$path → 200"
done

if [[ -f "$CERT" ]]; then
  printf '\n\033[1;32mSELESAI.\033[0m https://%s (build %s)\n' "$DOMAIN" "$BUILD_ID"
else
  printf '\n\033[1;32mSELESAI (masih HTTP).\033[0m http://%s (build %s)\n' "$DOMAIN" "$BUILD_ID"
  warn "Sertifikat HTTPS belum ada. Setelah DNS mengarah ke server ini, jalankan:"
  echo "  sudo certbot certonly --webroot -w $APP_DIR -d $DOMAIN -d www.$DOMAIN --deploy-hook 'systemctl reload apache2'"
  echo "  lalu jalankan ./build.sh lagi."
fi
