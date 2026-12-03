<?php
/* ============================================================
   SMT JEWELRY — Endpoint Konten
   GET  : ambil seluruh konten website (publik, password disembunyikan)
   POST : simpan seluruh konten (butuh login admin)
   ============================================================ */

require_once __DIR__ . '/db.php';
$pdo = db();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
  $d = get_content($pdo);
  if (isset($d['settings']['adminPassword'])) unset($d['settings']['adminPassword']);
  json_out($d);
}

if ($method === 'POST') {
  require_auth();
  $data = body_json();
  if (!$data || !is_array($data) || empty($data)) {
    json_out(['ok' => false, 'error' => 'Data tidak valid.'], 400);
  }
  try {
    save_content($pdo, $data);
  } catch (Exception $e) {
    json_out(['ok' => false, 'error' => 'Database sedang sibuk/terkunci, perubahan belum tersimpan. Coba lagi sebentar. (' . $e->getMessage() . ')'], 503);
  }
  json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Method tidak didukung.'], 405);
