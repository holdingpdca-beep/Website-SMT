<?php
/* ============================================================
   SMT JEWELRY — Upload gambar (butuh login)
   Menerima gambar base64 (hasil resize di browser),
   menyimpannya sebagai file di folder /uploads, dan
   mengembalikan URL-nya.
   ============================================================ */

require_once __DIR__ . '/config.php';
require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  json_out(['ok' => false, 'error' => 'Method tidak didukung.'], 405);
}

$b = body_json();
$img = isset($b['image']) ? (string)$b['image'] : '';

if (!preg_match('#^data:image/(png|jpe?g|webp|gif);base64,#i', $img, $m)) {
  json_out(['ok' => false, 'error' => 'Format gambar tidak dikenal.'], 400);
}

$ext = strtolower($m[1]);
if ($ext === 'jpeg') $ext = 'jpg';

$data = base64_decode(substr($img, strpos($img, ',') + 1));
if ($data === false) {
  json_out(['ok' => false, 'error' => 'Gagal membaca data gambar.'], 400);
}
if (strlen($data) > 6 * 1024 * 1024) {
  json_out(['ok' => false, 'error' => 'Gambar terlalu besar (maksimal 6MB).'], 400);
}

$dir = __DIR__ . '/../uploads';
if (!is_dir($dir)) @mkdir($dir, 0777, true);
if (!is_dir($dir) || !is_writable($dir)) {
  json_out(['ok' => false, 'error' => 'Folder uploads tidak bisa ditulis.'], 500);
}

$name = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
if (file_put_contents($dir . '/' . $name, $data) === false) {
  json_out(['ok' => false, 'error' => 'Gagal menyimpan file.'], 500);
}

json_out(['ok' => true, 'url' => 'uploads/' . $name]);
