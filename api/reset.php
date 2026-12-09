<?php
/* SMT JEWELRY — Reset konten ke tampilan awal (butuh login + POST + CSRF — H-2) */
require_once __DIR__ . '/db.php';
require_post();
require_auth();
require_csrf();
$pdo = db();

$def = @file_get_contents(__DIR__ . '/default-content.json');
if ($def === false) $def = '{}';
$data = json_decode($def, true);
if (!is_array($data)) $data = [];

/* Lewat save_content agar perubahan ini juga tercatat di riwayat (M-6),
   sehingga reset yang tidak sengaja masih bisa dipulihkan. */
save_content($pdo, $data, 'reset');
admin_log($pdo, 'reset');

json_out(['ok' => true]);
