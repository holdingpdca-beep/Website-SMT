<?php
/* SMT JEWELRY — Login admin (verifikasi password di server)
   Proteksi brute-force berbasis IP: lihat api/bruteforce.php. */
require_once __DIR__ . '/db.php';
require_post();
require_json_ct();
$pdo = db(); // db() juga menolak 403 bila IP sudah terblokir

$ip  = client_ip();
$now = time();

$b    = body_json();
$pass = isset($b['password']) ? (string)$b['password'] : '';

/* Identifier login. Proyek ini login admin tunggal (tanpa NIK/email), jadi
   default 'admin'. Bila kelak ada login NIK/email, kirim 'identifier' di body
   dan penghitungan per-identifier otomatis berlaku. */
$identifier = (isset($b['identifier']) && is_string($b['identifier']) && trim($b['identifier']) !== '')
  ? substr(trim($b['identifier']), 0, 190)
  : 'admin';

/* Hitung kegagalan DULU (atomik, sebelum verify) agar aman dari race, lalu
   evaluasi blokir. Fail-CLOSED bila query error (jangan biarkan serangan lolos). */
try {
  bf_increment($pdo, $ip, $identifier, $now);
  if (bf_evaluate_and_block($pdo, $ip, $now)) {
    bf_log($pdo, $ip, $identifier, 0, $now);
    json_out(['ok' => false, 'error' => 'Akses diblokir karena terlalu banyak percobaan gagal. Hubungi administrator.'], 403);
  }
} catch (Exception $e) {
  error_log('SMT brute-force check gagal: ' . $e->getMessage());
  json_out(['ok' => false, 'error' => 'Sistem sedang sibuk. Coba lagi sebentar.'], 503); // fail-closed
}

$row  = $pdo->query("SELECT v FROM site_settings WHERE k = 'admin_pass_hash'")->fetch();
$hash = $row ? $row['v'] : '';

if ($hash && password_verify($pass, $hash)) {
  try {
    bf_reset_ip($pdo, $ip);               // sukses → reset penghitung IP ini
    bf_log($pdo, $ip, $identifier, 1, $now);
  } catch (Exception $e) {}
  admin_log($pdo, 'login');
  session_regenerate_id(true);
  $_SESSION['smt_admin'] = true;
  $_SESSION['last'] = $now;
  $_SESSION['login_at'] = $now;
  json_out(['ok' => true, 'csrf' => csrf_token()]);
}

/* Gagal: catat audit, beri jeda, balas pesan GENERIK (tidak membedakan
   user tidak ada vs password salah). */
try { bf_log($pdo, $ip, $identifier, 0, $now); } catch (Exception $e) {}
sleep(1);
json_out(['ok' => false, 'error' => 'Kredensial tidak valid.'], 401);
