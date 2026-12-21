<?php
/* ============================================================
   SMT JEWELRY — Koneksi Database
   Pembuatan database/tabel & seed awal DIPINDAH ke api/setup.php
   (dijalankan sekali via CLI). db() di sini hanya MEMBUKA koneksi
   ke database yang sudah ada (M-8).
   ============================================================ */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/bruteforce.php';

function db() {
  static $pdo = null;
  if ($pdo) return $pdo;

  $opt = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ];
  /* TLS ke server DB bila CA disediakan (H-3) */
  if (DB_SSL_CA && defined('PDO::MYSQL_ATTR_SSL_CA')) {
    $opt[PDO::MYSQL_ATTR_SSL_CA] = DB_SSL_CA;
    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
      $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
  }

  try {
    $pdo = new PDO(
      "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
      DB_USER, DB_PASS, $opt
    );
  } catch (Exception $e) {
    error_log('SMT DB open: ' . $e->getMessage());
    json_out(['ok' => false, 'error' => 'Tidak dapat terhubung ke database. Hubungi admin sistem.'], 500);
  }

  try { $pdo->exec("SET SESSION innodb_lock_wait_timeout = 5"); } catch (Exception $e) {}

  /* Cek daftar IP terblokir di SETIAP request (tolak 403 bila terdaftar).
     Dijalankan sekali per request (koneksi di-cache via static). */
  bf_guard($pdo);

  return $pdo;
}

/* ---------- Helper URL aman di sisi server (M-6, lapisan kedua) ---------- */
function smt_safe_url($u) {
  $u = trim((string)$u);
  if ($u === '') return '';
  return preg_match('#^(https://|http://|uploads/|assets/|foto/|logo-volary\.png|data:image/)#i', $u) ? $u : '';
}

/* Telusuri & bersihkan field URL + batasi panjang teks (M-6) */
function smt_sanitize_content($data) {
  if (!is_array($data)) return $data;

  $clean = function (&$arr, $urlKeys) use (&$clean) {
    foreach ($arr as $k => &$v) {
      if (is_array($v)) { $clean($v, $urlKeys); continue; }
      if (is_string($v)) {
        if (strlen($v) > 20000) $v = substr($v, 0, 20000);           // batas panjang teks
        if (in_array($k, $urlKeys, true)) $v = smt_safe_url($v);     // sanitasi URL
      }
    }
    unset($v);
  };
  $urlKeys = ['logo', 'image', 'maps'];
  $clean($data, $urlKeys);

  // 'images' (array) di hero juga disanitasi
  if (isset($data['hero']['images']) && is_array($data['hero']['images'])) {
    $data['hero']['images'] = array_values(array_filter(array_map('smt_safe_url', $data['hero']['images'])));
    $data['hero']['images'] = array_slice($data['hero']['images'], 0, 30); // maks 30 gambar
  }
  // Batasi jumlah item array utama (hindari pembengkakan)
  foreach (['products' => 500, 'stores' => 100, 'categories' => 100, 'promotions' => 100, 'journal' => 100] as $key => $max) {
    if (isset($data[$key]) && is_array($data[$key])) $data[$key] = array_slice($data[$key], 0, $max);
  }
  return $data;
}

/* Ambil seluruh konten website sebagai array */
function get_content($pdo) {
  $row = $pdo->query("SELECT data FROM site_content WHERE id = 1")->fetch();
  $d = $row ? json_decode($row['data'], true) : [];
  return is_array($d) ? $d : [];
}

/* Simpan konten website (password admin TIDAK pernah disimpan di sini).
   Setiap simpan dicatat ke riwayat (M-6) & disanitasi (M-6). */
function save_content($pdo, $data, $note = 'save') {
  if (isset($data['settings']['adminPassword'])) unset($data['settings']['adminPassword']);
  if (isset($data['brand']['whatsapp'])) {
    $data['brand']['whatsapp'] = preg_replace('/\D/', '', (string)$data['brand']['whatsapp']);
  }
  $data = smt_sanitize_content($data);

  $json = json_encode($data, JSON_UNESCAPED_UNICODE);

  $st = $pdo->prepare("UPDATE site_content SET data = ?, updated_at = NOW() WHERE id = 1");
  $st->execute([$json]);

  try {
    $h = $pdo->prepare("INSERT INTO site_content_history (data, note, updated_at) VALUES (?, ?, NOW())");
    $h->execute([$json, substr($note, 0, 100)]);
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

/* Catat aktivitas admin untuk audit (M-4). Aman bila tabel belum ada. */
function admin_log($pdo, $action) {
  try {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $st = $pdo->prepare("INSERT INTO admin_log (ip, action, ts) VALUES (?, ?, NOW())");
    $st->execute([$ip, substr($action, 0, 40)]);
    $pdo->exec("DELETE FROM admin_log WHERE ts < (NOW() - INTERVAL 90 DAY)");
  } catch (Exception $e) {
    error_log('SMT admin_log: ' . $e->getMessage());
  }
}
