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

  /* 1) Konek tanpa nama DB, buat database bila belum ada.
        (Produksi: sebaiknya DB sudah dibuat oleh skrip setup & user aplikasi
        TIDAK punya hak CREATE — lihat GO-LIVE-CHECKLIST.md C-2.) */
  try {
    $root = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
    $root->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
  } catch (Exception $e) {
    error_log('SMT DB connect/create: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Gagal konek database. Pastikan MySQL menyala.'], 500);
  }

  /* 2) Konek ke database utama */
  try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
  } catch (Exception $e) {
    error_log('SMT DB open: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Gagal membuka database.'], 500);
  }

  /* Batasi waktu tunggu kunci baris agar tidak menggantung lama. */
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

  /* Riwayat versi konten (M-6) — setiap simpan dicatat sebagai baris baru */
  $pdo->exec("CREATE TABLE IF NOT EXISTS site_content_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    data LONGTEXT,
    note VARCHAR(100),
    updated_at DATETIME
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  /* Percobaan login untuk rate-limit & audit (H-3, M-7) */
  $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45),
    ok TINYINT DEFAULT 0,
    ts INT,
    INDEX (ip, ts)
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

  /* Password admin awal (C-1):
     - diambil dari env SMT_ADMIN_PASSWORD bila ada,
     - jika tidak, DIBUAT ACAK dan ditulis sekali ke file di luar akses web
       (INITIAL-ADMIN-PASSWORD.txt). TIDAK ada lagi password default yang
       diketahui publik. Ganti segera lewat menu Pengaturan. */
  $c2 = $pdo->query("SELECT COUNT(*) AS c FROM site_settings WHERE k = 'admin_pass_hash'")->fetch()['c'];
  if ($c2 == 0) {
    $plain = getenv('SMT_ADMIN_PASSWORD');
    if (!$plain) {
      $plain = bin2hex(random_bytes(9)); // 18 karakter acak
      @file_put_contents(
        __DIR__ . '/INITIAL-ADMIN-PASSWORD.txt',
        "Password admin awal: $plain\nDibuat: " . date('Y-m-d H:i:s') .
        "\nGANTI segera di menu Pengaturan, lalu HAPUS file ini.\n"
      );
    }
    $st = $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)");
    $st->execute([password_hash($plain, PASSWORD_DEFAULT)]);
  }
}

/* Ambil seluruh konten website sebagai array */
function get_content($pdo) {
  $row = $pdo->query("SELECT data FROM site_content WHERE id = 1")->fetch();
  $d = $row ? json_decode($row['data'], true) : [];
  return is_array($d) ? $d : [];
}

/* Simpan konten website (password admin TIDAK pernah disimpan di sini).
   Setiap simpan juga dicatat ke riwayat (M-6). */
function save_content($pdo, $data, $note = 'save') {
  if (isset($data['settings']['adminPassword'])) unset($data['settings']['adminPassword']);

  /* Sanitasi ringan di server (lapisan kedua, H-1/M-5): nomor WA hanya angka */
  if (isset($data['brand']['whatsapp'])) {
    $data['brand']['whatsapp'] = preg_replace('/\D/', '', (string)$data['brand']['whatsapp']);
  }

  $json = json_encode($data, JSON_UNESCAPED_UNICODE);

  $st = $pdo->prepare("UPDATE site_content SET data = ?, updated_at = NOW() WHERE id = 1");
  $st->execute([$json]);

  try {
    $h = $pdo->prepare("INSERT INTO site_content_history (data, note, updated_at) VALUES (?, ?, NOW())");
    $h->execute([$json, substr($note, 0, 100)]);
    /* Simpan maksimal 50 versi terakhir agar tidak membengkak */
    $pdo->exec("DELETE FROM site_content_history WHERE id < (
      SELECT min_id FROM (
        SELECT MIN(id) AS min_id FROM (
          SELECT id FROM site_content_history ORDER BY id DESC LIMIT 50
        ) t
      ) t2
    )");
  } catch (Exception $e) {
    error_log('SMT history: ' . $e->getMessage());
  }
}
