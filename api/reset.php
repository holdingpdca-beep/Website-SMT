<?php
/* SMT JEWELRY — Reset konten ke tampilan awal (butuh login) */
require_once __DIR__ . '/db.php';
require_auth();
$pdo = db();

$def = @file_get_contents(__DIR__ . '/default-content.json');
if ($def === false) $def = '{}';

$st = $pdo->prepare("UPDATE site_content SET data = ?, updated_at = NOW() WHERE id = 1");
$st->execute([$def]);

json_out(['ok' => true]);
