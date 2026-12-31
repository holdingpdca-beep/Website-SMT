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

/* Kredensial DB (L-5): WAJIB dari environment variable di produksi.
   Fallback root/kosong HANYA untuk DB lokal (XAMPP dev). Untuk host DB
   non-lokal tanpa env, koneksi sengaja dibiarkan gagal + log jelas,
   agar tidak diam-diam mencoba 'root' tanpa password. */
$smtDbUser = getenv('SMT_DB_USER');
$smtDbPass = getenv('SMT_DB_PASS');
if ($smtDbUser === false || $smtDbUser === '') {
  if (in_array(DB_HOST, ['127.0.0.1', 'localhost', '::1'], true)) {
    $smtDbUser = 'root';
    $smtDbPass = ($smtDbPass === false) ? '' : $smtDbPass;
  } else {
    error_log('SMT: SMT_DB_USER / SMT_DB_PASS belum di-set untuk host DB non-lokal (' . DB_HOST . ').');
    $smtDbUser = '';
    $smtDbPass = '';
  }
}
define('DB_USER', $smtDbUser);
define('DB_PASS', ($smtDbPass === false) ? '' : $smtDbPass);

/* Sertifikat CA untuk TLS ke DB (H-3). Kosong = tanpa TLS (lokal). */
define('DB_SSL_CA', getenv('SMT_DB_SSL_CA') ?: '');

/* ---------- Penyimpanan gambar: Alibaba Cloud OSS (opsional) ----------
   Bila SMT_OSS_ENABLED=1 dan kredensial lengkap, gambar yang diunggah admin
   disimpan ke OSS (bucket PUBLIC-READ) lalu ditampilkan lewat URL permanen
   https://... (tanpa signature/Expires, karena bucket publik). Bila tidak
   aktif, upload jatuh kembali ke folder lokal /uploads.
   PENTING: kredensial WAJIB dari environment variable — JANGAN hardcode di
   file ini dan JANGAN commit ke git (lihat api/.env.example). */
define('OSS_ENABLED',           in_array(strtolower((string)getenv('SMT_OSS_ENABLED')), ['1', 'true', 'on', 'yes'], true));
define('OSS_ACCESS_KEY_ID',     getenv('SMT_OSS_ACCESS_KEY_ID') ?: '');
define('OSS_ACCESS_KEY_SECRET', getenv('SMT_OSS_ACCESS_KEY_SECRET') ?: '');
define('OSS_BUCKET',            getenv('SMT_OSS_BUCKET') ?: '');
define('OSS_ENDPOINT',          getenv('SMT_OSS_ENDPOINT') ?: '');  // mis. oss-ap-southeast-5.aliyuncs.com (tanpa https:// & tanpa nama bucket)
define('OSS_PREFIX',            trim(getenv('SMT_OSS_PREFIX') ?: 'uploads', '/'));  // folder di dalam bucket
define('OSS_BASE_URL',          rtrim(getenv('SMT_OSS_BASE_URL') ?: '', '/'));      // opsional: domain/CDN kustom untuk menampilkan

/* Timeout sesi admin (detik) */
define('SMT_IDLE', 1800);  // 30 menit idle (M-2)
define('SMT_ABS', 28800);  // 8 jam absolut (L-7)

/* ---------- Proteksi brute-force login (SEMUA ambang dapat dikonfigurasi) ----------
   Dapat ditimpa lewat environment variable. Lihat api/bruteforce.php. */
define('SMT_BF_WINDOW',               (int)(getenv('SMT_BF_WINDOW')               ?: 86400));  // jendela waktu (detik), default 1 hari
define('SMT_BF_DISTINCT_IDENTIFIERS', (int)(getenv('SMT_BF_DISTINCT_IDENTIFIERS') ?: 3));      // min NIK/email berbeda per IP (aturan spec)
define('SMT_BF_FAILS_PER_IDENTIFIER', (int)(getenv('SMT_BF_FAILS_PER_IDENTIFIER') ?: 3));      // min kegagalan per identifier (aturan spec)
define('SMT_BF_IP_FAIL_THRESHOLD',    (int)(getenv('SMT_BF_IP_FAIL_THRESHOLD')    ?: 9));      // adaptasi login tunggal: total kegagalan per IP (default 3x3)
define('SMT_BF_RETENTION',            (int)(getenv('SMT_BF_RETENTION')            ?: 604800));  // retensi audit login_attempts (detik), default 7 hari

/* Proxy tepercaya untuk X-Forwarded-For (CSV IP atau CIDR, v4/v6).
   KOSONG = JANGAN percaya X-Forwarded-For sama sekali (aman untuk XAMPP lokal).
   Contoh produksi di belakang satu reverse proxy: '10.0.0.0/8,127.0.0.1'. */
define('SMT_TRUSTED_PROXIES', getenv('SMT_TRUSTED_PROXIES') ?: '');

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
  $now = time();
  // Idle timeout (M-2) + timeout absolut (L-7)
  if ((isset($_SESSION['last']) && ($now - $_SESSION['last']) > SMT_IDLE)
      || (isset($_SESSION['login_at']) && ($now - $_SESSION['login_at']) > SMT_ABS)) {
    $_SESSION = [];
    return false;
  }
  $_SESSION['last'] = $now;
  return true;
}

/* Pastikan admin sudah login, jika tidak hentikan dengan 401 */
function require_auth() {
  if (!session_active()) {
    json_out(['ok' => false, 'error' => 'Belum login (sesi berakhir). Silakan login kembali.'], 401);
  }
}
