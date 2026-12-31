<?php
/* ============================================================
   SMT JEWELRY — Upload objek ke Alibaba Cloud OSS
   ------------------------------------------------------------
   Implementasi langsung REST PUT + tanda tangan OSS Signature V1
   (HMAC-SHA1) — TIDAK butuh Composer / OSS SDK, cukup ekstensi
   PHP cURL yang biasanya sudah aktif di XAMPP/host.

   Dipakai oleh api/upload.php. Konfigurasi lewat environment
   variable (lihat api/config.php & api/.env.example).

   Catatan keamanan:
   - AccessKeySecret hanya dipakai di sisi SERVER untuk membuat
     tanda tangan. Tidak pernah dikirim ke browser.
   - Objek diunggah dengan ACL public-read sehingga URL GET-nya
     permanen & tidak perlu signature saat ditampilkan.
   ============================================================ */

require_once __DIR__ . '/config.php';

/* OSS aktif & kredensial lengkap? */
function oss_enabled() {
  return OSS_ENABLED
      && OSS_BUCKET !== '' && OSS_ENDPOINT !== ''
      && OSS_ACCESS_KEY_ID !== '' && OSS_ACCESS_KEY_SECRET !== ''
      && function_exists('curl_init');
}

/* Basis URL publik untuk menampilkan (domain kustom bila di-set) */
function oss_public_base() {
  if (OSS_BASE_URL !== '') return OSS_BASE_URL;                 // mis. https://cdn.contoh.com
  return 'https://' . OSS_BUCKET . '.' . OSS_ENDPOINT;          // mis. https://bucket.oss-ap-southeast-5.aliyuncs.com
}

/* Encode object key untuk URL, tapi biarkan '/' sebagai pemisah folder */
function _oss_encode_key($key) {
  return str_replace('%2F', '/', rawurlencode($key));
}

/**
 * Upload $data (string biner) ke OSS pada $objectKey (mis. "uploads/img_x.jpg").
 * Mengembalikan URL publik (string). Melempar Exception bila gagal.
 */
function oss_put_object($objectKey, $data, $contentType) {
  $objectKey  = ltrim($objectKey, '/');
  $date       = gmdate('D, d M Y H:i:s \G\M\T');
  $contentMd5 = base64_encode(md5($data, true));

  // Header x-oss-* yang dikanonikalisasi (urut & huruf kecil). ACL per-objek
  // public-read agar foto tetap tampil walau default ACL bucket berubah.
  $ossCanonHeaders = "x-oss-object-acl:public-read\n";
  $resource        = '/' . OSS_BUCKET . '/' . $objectKey;

  // String-to-sign (OSS Signature V1):
  // VERB\nContent-MD5\nContent-Type\nDate\nCanonicalizedOSSHeaders + CanonicalizedResource
  $stringToSign = "PUT\n" . $contentMd5 . "\n" . $contentType . "\n" . $date . "\n"
                . $ossCanonHeaders . $resource;
  $signature    = base64_encode(hash_hmac('sha1', $stringToSign, OSS_ACCESS_KEY_SECRET, true));

  $host = OSS_BUCKET . '.' . OSS_ENDPOINT;
  $url  = 'https://' . $host . '/' . _oss_encode_key($objectKey);

  $headers = [
    'Host: ' . $host,
    'Date: ' . $date,
    'Content-Type: ' . $contentType,
    'Content-MD5: ' . $contentMd5,
    'x-oss-object-acl: public-read',
    'Authorization: OSS ' . OSS_ACCESS_KEY_ID . ':' . $signature,
  ];

  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST  => 'PUT',
    CURLOPT_POSTFIELDS     => $data,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
  ]);
  $resp = curl_exec($ch);
  $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err  = curl_error($ch);
  curl_close($ch);

  if ($resp === false) {
    throw new Exception('Koneksi ke OSS gagal: ' . $err);
  }
  if ($code < 200 || $code >= 300) {
    throw new Exception('OSS menolak upload (HTTP ' . $code . '): ' . substr((string)$resp, 0, 300));
  }

  return oss_public_base() . '/' . _oss_encode_key($objectKey);
}
