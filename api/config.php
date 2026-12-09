<?php
/* ============================================================
   SMT JEWELRY — Konfigurasi Backend
   ------------------------------------------------------------
   PENTING (produksi): JANGAN pakai user "root" tanpa password.
   Buat user MySQL khusus aplikasi & isi kredensial lewat
   environment variable, lalu set DB_PASS dari env.
   Lihat GO-LIVE-CHECKLIST.md (C-2).
   ============================================================ */

define('DB_HOST', getenv('SMT_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('SMT_DB_PORT') ?: '3306');
define('DB_NAME', getenv('SMT_DB_NAME') ?: 'smt_jewelry');
define('DB_USER', getenv('SMT_DB_USER') ?: 'root');
define('DB_PASS', getenv('SMT_DB_PASS') ?: '');

/* Berapa lama sesi admin diam sebelum otomatis logout (detik) */
define('SMT_IDLE', 1800); // 30 menit

/* ---------- Pengaturan error (M-1, M-9) ----------
   Jangan tampilkan detail error ke pengunjung; tulis ke log server. */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

/* ---------- Cookie sesi aman (M-2) ----------
   secure=true otomatis bila diakses lewat HTTPS (aman untuk XAMPP http lokal
   maupun produksi https). Harus dipanggil SEBELUM session_start(). */
if (session_status() === PHP_SESSION_NONE) {
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Strict',
  ]);
  ini_set('session.use_strict_mode', '1');
  session_start();
}

/* Pastikan error fatal apa pun tetap membalas JSON (bukan HTML mentah). */
register_shutdown_function(function () {
  $e = error_get_last();
  if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
    error_log('SMT fatal: ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    if (!headers_sent()) {
      http_response_code(500);
      header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(['ok' => false, 'error' => 'Terjadi kesalahan di server.']);
  }
});

/* ---------- Helper respons JSON ---------- */
function json_out($data, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

/* Ambil body request sebagai array (JSON) */
function body_json() {
  $raw = file_get_contents('php://input');
  $d = json_decode($raw, true);
  return is_array($d) ? $d : [];
}

/* ---------- Keamanan request (H-2) ---------- */

/* Wajib method POST */
function require_post() {
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_out(['ok' => false, 'error' => 'Method tidak didukung.'], 405);
  }
}

/* Wajib Content-Type application/json (memaksa preflight CORS → blokir form CSRF) */
function require_json_ct() {
  $ct = $_SERVER['CONTENT_TYPE'] ?? ($_SERVER['HTTP_CONTENT_TYPE'] ?? '');
  if (stripos($ct, 'application/json') === false) {
    json_out(['ok' => false, 'error' => 'Content-Type harus application/json.'], 415);
  }
}

/* Token CSRF: dibuat sekali per sesi */
function csrf_token() {
  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf'];
}

/* Wajib token CSRF cocok (header X-CSRF-Token) */
function require_csrf() {
  $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
  if (empty($_SESSION['csrf']) || !is_string($sent) || !hash_equals($_SESSION['csrf'], $sent)) {
    json_out(['ok' => false, 'error' => 'Sesi tidak valid (token keamanan). Silakan muat ulang halaman admin.'], 403);
  }
}

/* ---------- Sesi admin (M-2 timeout + auth) ---------- */
function session_active() {
  if (empty($_SESSION['smt_admin'])) return false;
  if (isset($_SESSION['last']) && (time() - $_SESSION['last']) > SMT_IDLE) {
    $_SESSION = [];
    return false;
  }
  $_SESSION['last'] = time();
  return true;
}

/* Pastikan admin sudah login, jika tidak hentikan dengan 401 */
function require_auth() {
  if (!session_active()) {
    json_out(['ok' => false, 'error' => 'Belum login (sesi berakhir). Silakan login kembali.'], 401);
  }
}
