#!/usr/bin/env bash
# ============================================================
# VOLARY — Jalankan di LOKAL (development)
# ------------------------------------------------------------
# Pakai PHP built-in server (tanpa Apache/PM2) + MySQL lokal.
#   ./dev.sh                 → http://127.0.0.1:8000
#   PORT=9000 ./dev.sh       → ganti port
# Kredensial DB opsional di file .env (format KEY=VALUE, sudah di-.gitignore).
# Tanpa .env: DB 127.0.0.1, user root tanpa password, database smt_jewelry.
# Catatan: .htaccess (CSP/security headers) TIDAK berlaku di sini — hanya di Apache.
# ============================================================
set -euo pipefail
cd "$(dirname "$0")"

if [[ -f .env ]]; then
  while IFS='=' read -r k v || [[ -n "$k" ]]; do
    k="${k//[[:space:]]/}"
    [[ "$k" =~ ^[A-Z_][A-Z0-9_]*$ ]] || continue
    v="${v%$'\r'}"
    if [[ "$v" =~ ^\"(.*)\"$ || "$v" =~ ^\'(.*)\'$ ]]; then v="${BASH_REMATCH[1]}"; fi
    export "$k=$v"
  done < .env
fi

HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8000}"

command -v php >/dev/null || { echo "PHP belum terpasang."; exit 1; }
php -m | grep -qix pdo_mysql || { echo "Ekstensi PHP pdo_mysql belum aktif."; exit 1; }

# Buat tabel + data awal bila belum ada (aman dijalankan berulang)
php api/setup.php || { echo; echo "MySQL lokal belum siap / kredensial salah (cek .env)."; exit 1; }

echo
echo "  Website : http://$HOST:$PORT/"
echo "  Admin   : http://$HOST:$PORT/admin.html"
echo "  (Ctrl+C untuk berhenti)"
echo
exec php -d post_max_size=16M -d memory_limit=256M -d display_errors=0 -S "$HOST:$PORT"
