<?php
/* SMT JEWELRY — Login admin (verifikasi password di server) */
require_once __DIR__ . '/db.php';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  json_out(['ok' => false, 'error' => 'Method tidak didukung.'], 405);
}

$b = body_json();
$pass = isset($b['password']) ? (string)$b['password'] : '';

$row = $pdo->query("SELECT v FROM site_settings WHERE k = 'admin_pass_hash'")->fetch();
$hash = $row ? $row['v'] : '';

if ($hash && password_verify($pass, $hash)) {
  session_regenerate_id(true);
  $_SESSION['smt_admin'] = true;
  json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Password salah.']);
