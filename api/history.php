<?php
/* ============================================================
   SMT JEWELRY — Riwayat versi konten (M-5)
   GET  : daftar versi (butuh login)
   POST : pulihkan versi tertentu  { action:"restore", id:N }  (login + CSRF)
   ============================================================ */

require_once __DIR__ . '/db.php';
require_auth();
$pdo = db();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
  $rows = $pdo->query("SELECT id, note, updated_at FROM site_content_history ORDER BY id DESC LIMIT 50")->fetchAll();
  json_out(['ok' => true, 'versions' => $rows]);
}

if ($method === 'POST') {
  require_csrf();
  require_json_ct();
  $b = body_json();
  $action = isset($b['action']) ? (string)$b['action'] : '';
  $id = isset($b['id']) ? (int)$b['id'] : 0;

  if ($action === 'restore' && $id > 0) {
    $st = $pdo->prepare("SELECT data FROM site_content_history WHERE id = ?");
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
      json_out(['ok' => false, 'error' => 'Versi tidak ditemukan.'], 404);
    }
    $data = json_decode($row['data'], true);
    if (!is_array($data)) {
      json_out(['ok' => false, 'error' => 'Data versi rusak.'], 400);
    }
    try {
      save_content($pdo, $data, 'restore#' . $id);
      admin_log($pdo, 'restore');
    } catch (Exception $e) {
      error_log('SMT restore: ' . $e->getMessage());
      json_out(['ok' => false, 'error' => 'Gagal memulihkan versi.'], 503);
    }
    json_out(['ok' => true]);
  }

  json_out(['ok' => false, 'error' => 'Aksi tidak valid.'], 400);
}

json_out(['ok' => false, 'error' => 'Method tidak didukung.'], 405);
