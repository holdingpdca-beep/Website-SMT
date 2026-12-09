<?php
/* SMT JEWELRY — Login admin (verifikasi password di server) */
require_once __DIR__ . '/db.php';
require_post();
require_json_ct();
$pdo = db();

$ip  = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$now = time();

/* Cek rate-limit DULU, fail-CLOSED bila query error (M-4) */
try {
  $pdo->prepare("DELETE FROM login_attempts WHERE ts < ?")->execute([$now - 3600]);

  // per-IP: maks 5 gagal / 15 menit
  $q = $pdo->prepare("SELECT COUNT(*) AS c FROM login_attempts WHERE ip = ? AND ok = 0 AND ts > ?");
  $q->execute([$ip, $now - 900]);
  if ((int)$q->fetch()['c'] >= 5) {
    json_out(['ok' => false, 'error' => 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.'], 429);
  }

  // global: maks 50 gagal / jam (meredam serangan terdistribusi)
  $g = $pdo->query("SELECT COUNT(*) AS c FROM login_attempts WHERE ok = 0 AND ts > " . ($now - 3600))->fetch();
  if ((int)$g['c'] >= 50) {
    json_out(['ok' => false, 'error' => 'Sistem login sedang dibatasi sementara. Coba lagi nanti.'], 429);
  }
} catch (Exception $e) {
  error_log('SMT rate-limit check gagal: ' . $e->getMessage());
  json_out(['ok' => false, 'error' => 'Sistem sedang sibuk. Coba lagi sebentar.'], 503); // fail-closed
}

$b = body_json();
$pass = isset($b['password']) ? (string)$b['password'] : '';

/* Catat percobaan sebagai GAGAL dulu, SEBELUM verify (hindari race — M-4) */
try { $pdo->prepare("INSERT INTO login_attempts (ip, ok, ts) VALUES (?, 0, ?)")->execute([$ip, $now]); } catch (Exception $e) {}

$row  = $pdo->query("SELECT v FROM site_settings WHERE k = 'admin_pass_hash'")->fetch();
$hash = $row ? $row['v'] : '';

if ($hash && password_verify($pass, $hash)) {
  try {
    $pdo->prepare("DELETE FROM login_attempts WHERE ip = ? AND ok = 0")->execute([$ip]);
    $pdo->prepare("INSERT INTO login_attempts (ip, ok, ts) VALUES (?, 1, ?)")->execute([$ip, $now]);
  } catch (Exception $e) {}
  admin_log($pdo, 'login');
  session_regenerate_id(true);
  $_SESSION['smt_admin'] = true;
  $_SESSION['last'] = $now;
  $_SESSION['login_at'] = $now;
  json_out(['ok' => true, 'csrf' => csrf_token()]);
}

/* Gagal: percobaan sudah tercatat di atas; beri jeda, balas 401 */
sleep(1);
json_out(['ok' => false, 'error' => 'Password salah.'], 401);
