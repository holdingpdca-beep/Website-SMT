<?php
/* SMT JEWELRY — Ganti password admin (butuh login) */
require_once __DIR__ . '/db.php';
require_auth();
$pdo = db();

$b = body_json();
$p = isset($b['password']) ? trim((string)$b['password']) : '';
if (strlen($p) < 4) {
  json_out(['ok' => false, 'error' => 'Password baru minimal 4 karakter.'], 400);
}

$st = $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)
                     ON DUPLICATE KEY UPDATE v = VALUES(v)");
$st->execute([password_hash($p, PASSWORD_DEFAULT)]);

json_out(['ok' => true]);
