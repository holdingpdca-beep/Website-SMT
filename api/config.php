<?php
/* ============================================================
   SMT JEWELRY — Konfigurasi Backend (XAMPP)
   Ubah kredensial di bawah bila MySQL Anda memakai user/password lain.
   Default XAMPP: user "root" tanpa password.
   ============================================================ */

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'smt_jewelry');   // database dibuat otomatis bila belum ada
define('DB_USER', 'root');
define('DB_PASS', '');

/* ---------- Pengaturan dasar ---------- */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

/* Pastikan error fatal apa pun tetap membalas JSON (bukan HTML mentah),
   agar panel admin menampilkan pesan yang jelas, bukan ikut blank/logout. */
register_shutdown_function(function () {
  $e = error_get_last();
  if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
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
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

/* Ambil body request sebagai array (JSON) */
function body_json() {
  $raw = file_get_contents('php://input');
  $d = json_decode($raw, true);
  return is_array($d) ? $d : [];
}

/* Pastikan admin sudah login, jika tidak hentikan dengan 401 */
function require_auth() {
  if (empty($_SESSION['smt_admin'])) {
    json_out(['ok' => false, 'error' => 'Belum login (sesi berakhir). Silakan login kembali.'], 401);
  }
}
