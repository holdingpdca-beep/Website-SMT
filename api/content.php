<?php
/* ============================================================
   SMT JEWELRY — Endpoint Konten
   GET  : ambil seluruh konten website (publik, password disembunyikan)
   POST : simpan seluruh konten (butuh login admin + CSRF)
   ============================================================ */

require_once __DIR__ . '/db.php';
$pdo = db();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
  $d = get_content($pdo);
  if (isset($d['settings']['adminPassword'])) unset($d['settings']['adminPassword']);
  json_out($d);
}

if ($method === 'POST') {
  require_auth();
  require_csrf();
  require_json_ct();

  /* Batas ukuran body (M-5) — maksimal 2 MB */
  $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
  if ($len > 2 * 1024 * 1024) {
    json_out(['ok' => false, 'error' => 'Data terlalu besar.'], 413);
  }

  $data = body_json();

  /* Validasi skema minimal (M-5): tolak body yang strukturnya tidak wajar
     agar satu request salah/jahat tidak merusak seluruh website. */
  if (!is_array($data) || empty($data)
      || !isset($data['brand'])    || !is_array($data['brand'])
      || !isset($data['products']) || !is_array($data['products'])
      || !isset($data['stores'])   || !is_array($data['stores'])) {
    json_out(['ok' => false, 'error' => 'Struktur data tidak valid.'], 400);
  }

  try {
    save_content($pdo, $data, 'save');
    admin_log($pdo, 'save');
  } catch (Exception $e) {
    error_log('SMT save_content: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Database sedang sibuk/terkunci, perubahan belum tersimpan. Coba lagi sebentar.'], 503);
  }
  json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Method tidak didukung.'], 405);
