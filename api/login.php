<?php
/* SMT JEWELRY — Login admin (verifikasi password di server) */
require_once __DIR__ . '/db.php';
require_post();
require_json_ct();
$pdo = db();

$ip  = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$now = time();

/* Bersihkan percobaan lama (> 1 jam) */
try { $pdo->prepare("DELETE FROM login_attempts WHERE ts < ?")->execute([$now - 3600]); } catch (Exception $e) {}

/* Rate-limit: maksimal 5 gagal per IP dalam 15 menit (H-3) */
try {
  $q = $pdo->prepare("SELECT COUNT(*) AS c FROM login_attempts WHERE ip = ? AND ok = 0 AND ts > ?");
  $q->execute([$ip, $now - 900]);
  if ((int)$q->fetch()['c'] >= 5) {
    json_out(['ok' => false, 'error' => 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.'], 429);
  }
} catch (Exception $e) {}

$b = body_json();
$pass = isset($b['password']) ? (string)$b['password'] : '';

$row  = $pdo->query("SELECT v FROM site_settings WHERE k = 'admin_pass_hash'")->fetch();
$hash = $row ? $row['v'] : '';

if ($hash && password_verify($pass, $hash)) {
  try {
    $pdo->prepare("DELETE FROM login_attempts WHERE ip = ? AND ok = 0")->execute([$ip]);
    $pdo->prepare("INSERT INTO login_attempts (ip, ok, ts) VALUES (?, 1, ?)")->execute([$ip, $now]);
  } catch (Exception $e) {}
  session_regenerate_id(true);
  $_SESSION['smt_admin'] = true;
  $_SESSION['last'] = $now;
  json_out(['ok' => true, 'csrf' => csrf_token()]);
}

/* Gagal: catat, beri jeda, balas 401 */
try { $pdo->prepare("INSERT INTO login_attempts (ip, ok, ts) VALUES (?, 0, ?)")->execute([$ip, $now]); } catch (Exception $e) {}
sleep(1);
json_out(['ok' => false, 'error' => 'Password salah.'], 401);
