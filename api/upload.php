<?php
/* ============================================================
   SMT JEWELRY — Upload gambar (butuh login + POST + CSRF)
   Menerima gambar base64 (hasil resize di browser),
   memverifikasi bahwa isinya benar-benar gambar, menyimpannya
   ke Alibaba Cloud OSS (bila OSS_BUCKET di-set) atau ke folder
   /uploads (lokal/dev), dan mengembalikan URL-nya.
   ============================================================ */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/oss.php';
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

$name = 'img_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
<<<<<<< HEAD

if (getenv('OSS_BUCKET')) {
  $url = oss_put('uploads/' . $name, $data, $info['mime']);
  if ($url === null) {
    json_out(['ok' => false, 'error' => 'Gagal menyimpan file.'], 500);
  }
} else {
  // Tanpa OSS (development lokal): simpan ke folder uploads/
  $dir = __DIR__ . '/../uploads';
  if (!is_dir($dir)) @mkdir($dir, 0755, true);
  if (!is_dir($dir) || !is_writable($dir)) {
    json_out(['ok' => false, 'error' => 'Folder uploads tidak bisa ditulis.'], 500);
  }
  if (file_put_contents($dir . '/' . $name, $data) === false) {
    error_log('SMT upload: gagal menulis ' . $name);
    json_out(['ok' => false, 'error' => 'Gagal menyimpan file.'], 500);
  }
  $url = 'uploads/' . $name;
=======
$ctMap = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
$contentType = $ctMap[$ext] ?? 'application/octet-stream';

/* ---------- Mode cloud: simpan ke Alibaba Cloud OSS ---------- */
if (oss_enabled()) {
  $objectKey = (OSS_PREFIX !== '' ? OSS_PREFIX . '/' : '') . $name;
  try {
    $url = oss_put_object($objectKey, $data, $contentType);
  } catch (Exception $e) {
    error_log('SMT upload OSS: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Gagal mengunggah gambar ke penyimpanan cloud.'], 502);
  }
  admin_log(db(), 'upload');
  json_out(['ok' => true, 'url' => $url]);
}

/* ---------- Mode lokal (fallback): simpan ke folder /uploads ---------- */
$dir = __DIR__ . '/../uploads';
if (!is_dir($dir)) @mkdir($dir, 0755, true);
if (!is_dir($dir) || !is_writable($dir)) {
  json_out(['ok' => false, 'error' => 'Folder uploads tidak bisa ditulis.'], 500);
}

if (file_put_contents($dir . '/' . $name, $data) === false) {
  error_log('SMT upload: gagal menulis ' . $name);
  json_out(['ok' => false, 'error' => 'Gagal menyimpan file.'], 500);
>>>>>>> f589e7c (Update Website SMT)
}

admin_log(db(), 'upload');
json_out(['ok' => true, 'url' => $url]);

/* ---------- Alibaba Cloud OSS: PutObject (Signature V4) ----------
   Env: OSS_REGION, OSS_BUCKET, OSS_ACCESS_KEY_ID, OSS_ACCESS_KEY_SECRET,
        OSS_ENDPOINT, OSS_PUBLIC_BASE_URL.
   Objek harus bisa dibaca publik lewat OSS_PUBLIC_BASE_URL (bucket
   public-read, atau CDN di depan bucket). Return URL publik / null. */
function oss_put($key, $body, $mime) {
  $bucket = (string)getenv('OSS_BUCKET');
  $region = preg_replace('#^oss-#', '', (string)getenv('OSS_REGION'));        // "oss-ap-southeast-5" → "ap-southeast-5"
  $endpoint = preg_replace('#^https?://#', '', rtrim((string)getenv('OSS_ENDPOINT'), '/'));
  $keyId  = (string)getenv('OSS_ACCESS_KEY_ID');
  $secret = (string)getenv('OSS_ACCESS_KEY_SECRET');
  $base   = rtrim((string)getenv('OSS_PUBLIC_BASE_URL'), '/');
  if ($region === '' || $endpoint === '' || $keyId === '' || $secret === ''
      || stripos($base, 'https://') !== 0 || !function_exists('curl_init')) {
    error_log('SMT OSS: konfigurasi OSS_* belum lengkap / OSS_PUBLIC_BASE_URL bukan https / ekstensi curl tidak ada.');
    return null;
  }

  $path  = str_replace('%2F', '/', rawurlencode($key));
  $now   = gmdate('Ymd\THis\Z');
  $date  = substr($now, 0, 8);
  $scope = "$date/$region/oss/aliyun_v4_request";

  $canonicalHeaders = "content-type:$mime\n"
                    . "x-oss-content-sha256:UNSIGNED-PAYLOAD\n"
                    . "x-oss-date:$now\n";
  $canonicalRequest = "PUT\n/$bucket/$path\n\n$canonicalHeaders\n\nUNSIGNED-PAYLOAD";
  $stringToSign = "OSS4-HMAC-SHA256\n$now\n$scope\n" . hash('sha256', $canonicalRequest);

  $k = hash_hmac('sha256', $date, 'aliyun_v4' . $secret, true);
  $k = hash_hmac('sha256', $region, $k, true);
  $k = hash_hmac('sha256', 'oss', $k, true);
  $k = hash_hmac('sha256', 'aliyun_v4_request', $k, true);
  $signature = hash_hmac('sha256', $stringToSign, $k);

  $ch = curl_init("https://$bucket.$endpoint/$path");
  curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST  => 'PUT',
    CURLOPT_POSTFIELDS     => $body,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => [
      "Content-Type: $mime",
      'Cache-Control: public, max-age=31536000',   // nama file unik → aman di-cache lama
      'x-oss-content-sha256: UNSIGNED-PAYLOAD',
      "x-oss-date: $now",
      "Authorization: OSS4-HMAC-SHA256 Credential=$keyId/$scope, Signature=$signature",
      'Expect:',
    ],
  ]);
  $resp = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  $err  = curl_error($ch);
  curl_close($ch);

  if ($code !== 200) {
    error_log("SMT OSS: PUT $key gagal (HTTP $code) $err " . substr((string)$resp, 0, 500));
    return null;
  }
  return "$base/$path";
}
