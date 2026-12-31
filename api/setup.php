<?php
/* ============================================================
   SMT JEWELRY — Setup sekali jalan (CLI ONLY)
   Jalankan dari terminal:  php api/setup.php
   Membuat database (bila punya hak) + tabel + mengisi data awal.
   Password admin awal: dari env SMT_ADMIN_PASSWORD_HASH (hash bcrypt/argon2,
   BUKAN password asli). Password asli tidak pernah ditulis di file/log.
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

/* 4) Seed password admin dari HASH (bukan password asli) */
$c2 = $pdo->query("SELECT COUNT(*) AS c FROM site_settings WHERE k = 'admin_pass_hash'")->fetch()['c'];
$hashCmd = "read -rs P; printf '%s' \"\$P\" | php -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'; unset P";
if ($c2 == 0) {
  $hash = (string)getenv('SMT_ADMIN_PASSWORD_HASH');
  if ($hash !== '' && password_get_info($hash)['algo']) {
    $pdo->prepare("INSERT INTO site_settings (k, v) VALUES ('admin_pass_hash', ?)")->execute([$hash]);
    out("Password admin diisi dari SMT_ADMIN_PASSWORD_HASH.");
  } else {
    out("PERINGATAN: password admin BELUM ada" . ($hash !== '' ? " (SMT_ADMIN_PASSWORD_HASH bukan hash yang valid)." : "."));
    out("Buat hash:   $hashCmd");
    out("Lalu isi SMT_ADMIN_PASSWORD_HASH di .env dan jalankan ulang, atau INSERT langsung ke site_settings (lihat database.sql).");
  }
} else {
  out("Password admin sudah ada, dilewati.");
  out("Lupa password? Buat hash baru lalu UPDATE site_settings SET v='<hash>' WHERE k='admin_pass_hash'.");
}

out("Setup selesai.");
