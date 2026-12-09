<?php
/* SMT JEWELRY — Ganti password admin (butuh login + POST + CSRF + password lama) */
require_once __DIR__ . '/db.php';
require_post();
require_auth();
require_csrf();
require_json_ct();
$pdo = db();

$b = body_json();
/* L-4: TIDAK di-trim agar konsisten dengan login. */
$cur = isset($b['current_password']) ? (string)$b['current_password'] : '';
$new = isset($b['password']) ? (string)$b['password'] : '';

/* M-3: verifikasi password lama agar sesi yang ditinggal/terbajak
   tidak bisa langsung mengunci pemilik akun. */
$row  = $pdo->query("SELECT v FROM site_settings WHERE k = 'admin_pass_hash'")->fetch();
$hash = $row ? $row['v'] : '';
if (!$hash || !password_verify($cur, $hash)) {
  json_out(['ok' => false, 'error' => 'Password lama salah.'], 403);
}

if (strlen($new) < 12) {
  json_out(['ok' => false, 'error' => 'Password baru minimal 12 karakter.'], 400);
}

$st = $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)
                     ON DUPLICATE KEY UPDATE v = VALUES(v)");
$st->execute([password_hash($new, PASSWORD_DEFAULT)]);
admin_log($pdo, 'password');

json_out(['ok' => true]);
