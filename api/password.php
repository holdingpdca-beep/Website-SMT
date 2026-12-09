<?php
/* SMT JEWELRY — Ganti password admin (butuh login + POST + CSRF) */
require_once __DIR__ . '/db.php';
require_post();
require_auth();
require_csrf();
require_json_ct();
$pdo = db();

$b = body_json();
/* L-4: TIDAK di-trim agar konsisten dengan login (login tidak men-trim). */
$p = isset($b['password']) ? (string)$b['password'] : '';
if (strlen($p) < 12) {
  json_out(['ok' => false, 'error' => 'Password baru minimal 12 karakter.'], 400);
}

$st = $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)
                     ON DUPLICATE KEY UPDATE v = VALUES(v)");
$st->execute([password_hash($p, PASSWORD_DEFAULT)]);

json_out(['ok' => true]);
