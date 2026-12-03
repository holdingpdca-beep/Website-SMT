<?php
/* ============================================================
   SMT JEWELRY — Koneksi Database + Auto Setup
   - Membuat database & tabel otomatis bila belum ada
   - Mengisi (seed) data awal dari default-content.json
   ============================================================ */

require_once __DIR__ . '/config.php';

function db() {
  static $pdo = null;
  if ($pdo) return $pdo;

  $opt = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ];

  /* 1) Konek tanpa nama DB, buat database bila belum ada */
  try {
    $root = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
    $root->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  } catch (Exception $e) {
    json_out(['ok' => false, 'error' => 'Gagal konek MySQL. Pastikan modul MySQL di XAMPP sudah "Start". Detail: ' . $e->getMessage()], 500);
  }

  /* 2) Konek ke database utama */
  try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
  } catch (Exception $e) {
    json_out(['ok' => false, 'error' => 'Gagal membuka database ' . DB_NAME . '. Detail: ' . $e->getMessage()], 500);
  }

  /* Batasi waktu tunggu kunci baris (default 50 dtk). Bila baris terkunci
     transaksi lain, penyimpanan gagal cepat (5 dtk) dengan pesan jelas —
     bukan menggantung lama lalu crash. */
  try { $pdo->exec("SET SESSION innodb_lock_wait_timeout = 5"); } catch (Exception $e) {}

  /* 3) Buat tabel bila belum ada */
  $pdo->exec("CREATE TABLE IF NOT EXISTS site_content (
    id INT PRIMARY KEY,
    data LONGTEXT,
    updated_at DATETIME
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $pdo->exec("CREATE TABLE IF NOT EXISTS site_settings (
    k VARCHAR(50) PRIMARY KEY,
    v TEXT
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  ensure_seed($pdo);
  return $pdo;
}

/* Isi data awal bila tabel masih kosong */
function ensure_seed($pdo) {
  $c = $pdo->query("SELECT COUNT(*) AS c FROM site_content WHERE id = 1")->fetch()['c'];
  if ($c == 0) {
    $def = @file_get_contents(__DIR__ . '/default-content.json');
    if ($def === false) $def = '{}';
    $st = $pdo->prepare("INSERT INTO site_content (id, data, updated_at) VALUES (1, ?, NOW())");
    $st->execute([$def]);
  }

  $c2 = $pdo->query("SELECT COUNT(*) AS c FROM site_settings WHERE k = 'admin_pass_hash'")->fetch()['c'];
  if ($c2 == 0) {
    $st = $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)");
    $st->execute([password_hash('admin123', PASSWORD_DEFAULT)]);
  }
}

/* Ambil seluruh konten website sebagai array */
function get_content($pdo) {
  $row = $pdo->query("SELECT data FROM site_content WHERE id = 1")->fetch();
  $d = $row ? json_decode($row['data'], true) : [];
  return is_array($d) ? $d : [];
}

/* Simpan konten website (password admin TIDAK pernah disimpan di sini) */
function save_content($pdo, $data) {
  if (isset($data['settings']['adminPassword'])) unset($data['settings']['adminPassword']);
  $json = json_encode($data, JSON_UNESCAPED_UNICODE);
  $st = $pdo->prepare("UPDATE site_content SET data = ?, updated_at = NOW() WHERE id = 1");
  $st->execute([$json]);
}
