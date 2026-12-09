<?php
/* ============================================================
   SMT JEWELRY — Setup sekali jalan (CLI ONLY)
   Jalankan dari terminal:  php api/setup.php
   Membuat database (bila punya hak) + tabel + mengisi data awal.
   Password admin awal: dari env SMT_ADMIN_PASSWORD, atau dibuat acak.
   ============================================================ */

if (PHP_SAPI !== 'cli') {
  http_response_code(403);
  header('Content-Type: text/plain; charset=utf-8');
  exit("setup.php hanya boleh dijalankan lewat command line (php api/setup.php).\n");
}

require_once __DIR__ . '/config.php';

function out($s) { fwrite(STDOUT, $s . "\n"); }

$opt = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
if (DB_SSL_CA && defined('PDO::MYSQL_ATTR_SSL_CA')) {
  $opt[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
  if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
    $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
  }
}

/* 1) Konek ke DB_NAME; bila belum ada, coba buat (butuh hak CREATE). */
try {
  $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
  out("Terhubung ke database '" . DB_NAME . "'.");
} catch (Exception $e) {
  out("Database belum ada / tidak bisa dibuka, mencoba membuat...");
  try {
    $root = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
    $root->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo = new PDO("mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS, $opt);
    out("Database '" . DB_NAME . "' dibuat.");
  } catch (Exception $e2) {
    out("GAGAL: " . $e2->getMessage());
    out("Pastikan database '" . DB_NAME . "' sudah dibuat DevOps dan user aplikasi punya akses.");
    exit(1);
  }
}

/* 2) Buat tabel */
$pdo->exec("CREATE TABLE IF NOT EXISTS site_content (
  id INT PRIMARY KEY, data LONGTEXT, updated_at DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS site_settings (
  k VARCHAR(50) PRIMARY KEY, v TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS site_content_history (
  id INT AUTO_INCREMENT PRIMARY KEY, data LONGTEXT, note VARCHAR(100), updated_at DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45), ok TINYINT DEFAULT 0, ts INT, INDEX (ip, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS admin_log (
  id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45), action VARCHAR(40), ts DATETIME, INDEX (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
out("Tabel siap.");

/* 3) Seed konten awal bila kosong */
$c = $pdo->query("SELECT COUNT(*) AS c FROM site_content WHERE id = 1")->fetch()['c'];
if ($c == 0) {
  $def = @file_get_contents(__DIR__ . '/default-content.json');
  if ($def === false) $def = '{}';
  $pdo->prepare("INSERT INTO site_content (id, data, updated_at) VALUES (1, ?, NOW())")->execute([$def]);
  out("Konten awal diisi dari default-content.json (data contoh — ganti lewat admin).");
} else {
  out("Konten sudah ada, dilewati.");
}

/* 4) Seed password admin (H-2/M-7) */
$c2 = $pdo->query("SELECT COUNT(*) AS c FROM site_settings WHERE k = 'admin_pass_hash'")->fetch()['c'];
if ($c2 == 0) {
  $plain = getenv('SMT_ADMIN_PASSWORD');
  if ($plain) {
    $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)")
        ->execute([password_hash($plain, PASSWORD_DEFAULT)]);
    out("Password admin diambil dari SMT_ADMIN_PASSWORD.");
  } else {
    $plain = bin2hex(random_bytes(9)); // 18 karakter acak
    // JANGAN tulis ke webroot. Tulis ke LUAR webroot + log, dan tampilkan di CLI.
    $outside = dirname(__DIR__, 2) . '/smt-initial-password.txt';
    $wroteFile = @file_put_contents($outside,
      "Password admin awal: $plain\nDibuat: " . date('Y-m-d H:i:s') . "\nGANTI segera lewat menu Pengaturan, lalu hapus file ini.\n") !== false;
    $wroteLog = error_log('SMT setup: password admin awal = ' . $plain);
    if ($wroteFile || $wroteLog) {
      $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)")
          ->execute([password_hash($plain, PASSWORD_DEFAULT)]);
      out("========================================================");
      out("PASSWORD ADMIN AWAL: $plain");
      out("GANTI segera lewat menu Pengaturan di admin.html.");
      if ($wroteFile) out("(Juga disimpan di: $outside — hapus setelah ganti password.)");
      out("========================================================");
    } else {
      out("GAGAL mencatat password awal — hash TIDAK disimpan. Jalankan ulang setup.php.");
    }
  }
} else {
  out("Password admin sudah ada, dilewati.");
  out("Lupa password? Hapus baris admin_pass_hash di site_settings lalu jalankan setup.php lagi.");
}

out("Setup selesai.");
