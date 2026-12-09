<?php
/* ============================================================
   SMT JEWELRY — Upload gambar (butuh login + POST + CSRF)
   Menerima gambar base64 (hasil resize di browser),
   memverifikasi bahwa isinya benar-benar gambar, menyimpannya
   ke folder /uploads, dan mengembalikan URL-nya.
   ============================================================ */

require_once __DIR__ . '/db.php';
require_post();
require_auth();
require_csrf();
require_json_ct();

$b = body_json();
$img = isset($b['image']) ? (string)$b['image'] : '';

if (!preg_match('#^data:image/(png|jpe?g|webp|gif);base64,#i', $img, $m)) {
  json_out(['ok' => false, 'error' => 'Format gambar tidak dikenal.'], 400);
}
$ext = strtolower($m[1]);
if ($ext === 'jpeg') $ext = 'jpg';

$b64 = substr($img, strpos($img, ',') + 1);

/* M-3: cek ukuran string base64 sebelum decode (hindari decode data raksasa) */
if (strlen($b64) > 9 * 1024 * 1024) {
  json_out(['ok' => false, 'error' => 'Gambar terlalu besar (maksimal 6MB).'], 400);
}

$data = base64_decode($b64, true); // strict
if ($data === false) {
  json_out(['ok' => false, 'error' => 'Data gambar tidak valid.'], 400);
}
if (strlen($data) > 6 * 1024 * 1024) {
  json_out(['ok' => false, 'error' => 'Gambar terlalu besar (maksimal 6MB).'], 400);
}

/* M-3: verifikasi isi benar-benar gambar & cocok dengan ekstensi */
$info = @getimagesizefromstring($data);
if ($info === false) {
  json_out(['ok' => false, 'error' => 'File bukan gambar yang valid.'], 400);
}
$allowed = [
  IMAGETYPE_PNG  => 'png',
  IMAGETYPE_JPEG => 'jpg',
  IMAGETYPE_WEBP => 'webp',
  IMAGETYPE_GIF  => 'gif',
];
$realType = $info[2] ?? 0;
if (!isset($allowed[$realType])) {
  json_out(['ok' => false, 'error' => 'Tipe gambar tidak diizinkan.'], 400);
}
$ext = $allowed[$realType]; // pakai tipe sebenarnya, bukan yang diklaim

$dir = __DIR__ . '/../uploads';
if (!is_dir($dir)) @mkdir($dir, 0755, true);
if (!is_dir($dir) || !is_writable($dir)) {
  json_out(['ok' => false, 'error' => 'Folder uploads tidak bisa ditulis.'], 500);
}

$name = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
if (file_put_contents($dir . '/' . $name, $data) === false) {
  error_log('SMT upload: gagal menulis ' . $name);
  json_out(['ok' => false, 'error' => 'Gagal menyimpan file.'], 500);
}

admin_log(db(), 'upload');
json_out(['ok' => true, 'url' => 'uploads/' . $name]);
