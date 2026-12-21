<?php
/* ============================================================
   SMT JEWELRY — Proteksi brute-force login berbasis IP
   ------------------------------------------------------------
   Tiga tabel (dibuat di api/setup.php):
     - login_attempts : catatan audit tiap percobaan (ip, identifier, ok, ts)
     - rate_limits    : penghitung kegagalan per (ip, identifier) dalam jendela
     - blocked_ips    : daftar IP terblokir (ip, reason, created_at)

   Aturan (SEMUA ambang dapat dikonfigurasi, lihat config.php / env):
     (A) Aturan spec (generik, multi-identifier):
         blokir bila 1 IP memakai >= SMT_BF_DISTINCT_IDENTIFIERS identifier
         (NIK/email) berbeda yang MASING-MASING gagal
         >= SMT_BF_FAILS_PER_IDENTIFIER kali dalam SMT_BF_WINDOW.
     (B) Aturan adaptasi (proyek ini login admin tunggal, tanpa NIK/email):
         blokir bila TOTAL kegagalan dari 1 IP >= SMT_BF_IP_FAIL_THRESHOLD
         dalam SMT_BF_WINDOW.
     IP diblokir bila (A) ATAU (B) terpenuhi.

   Unblock: menghapus baris dari blocked_ips membuat IP langsung bisa akses
   lagi; trigger DB (trg_blocked_ips_unblock) mereset rate_limits IP tsb.
   Fungsi bf_unblock() melakukan keduanya di level aplikasi (fallback bila
   trigger tidak terpasang).
   ============================================================ */

require_once __DIR__ . '/config.php';

/* ---------- Konfigurasi dengan override (untuk testabilitas) ----------
   Produksi memakai konstanta dari config.php (diisi dari env). Test dapat
   menimpa nilai lewat bf_set_override() tanpa mengubah perilaku produksi. */
function &bf__overrides() { static $o = []; return $o; }
function bf_set_override($arr) { $o = &bf__overrides(); foreach ($arr as $k => $v) $o[$k] = $v; }
function bf_reset_override() { $o = &bf__overrides(); $o = []; }

function bf_cfg($key) {
  $o = &bf__overrides();
  if (array_key_exists($key, $o)) return $o[$key];
  switch ($key) {
    case 'window':          return defined('SMT_BF_WINDOW') ? SMT_BF_WINDOW : 86400;
    case 'distinct':        return defined('SMT_BF_DISTINCT_IDENTIFIERS') ? SMT_BF_DISTINCT_IDENTIFIERS : 3;
    case 'fails_per_id':    return defined('SMT_BF_FAILS_PER_IDENTIFIER') ? SMT_BF_FAILS_PER_IDENTIFIER : 3;
    case 'ip_threshold':    return defined('SMT_BF_IP_FAIL_THRESHOLD') ? SMT_BF_IP_FAIL_THRESHOLD : 9;
    case 'retention':       return defined('SMT_BF_RETENTION') ? SMT_BF_RETENTION : 604800;
    case 'trusted_proxies':
      $raw = defined('SMT_TRUSTED_PROXIES') ? SMT_TRUSTED_PROXIES : '';
      return array_values(array_filter(array_map('trim', explode(',', (string)$raw))));
  }
  return null;
}

/* ============================================================
   Resolusi IP klien — X-Forwarded-For HANYA dipercaya bila request
   datang dari proxy tepercaya (SMT_TRUSTED_PROXIES). Default kosong =
   JANGAN pernah percaya XFF (pakai REMOTE_ADDR apa adanya).
   ============================================================ */
function bf_ip_matches($ip, $cidr) {
  $ip = (string)$ip; $cidr = (string)$cidr;
  if ($cidr === '') return false;
  if (strpos($cidr, '/') === false) {
    $a = @inet_pton($ip); $b = @inet_pton($cidr);
    return $a !== false && $b !== false && $a === $b;
  }
  list($net, $bits) = explode('/', $cidr, 2);
  $ipb = @inet_pton($ip); $netb = @inet_pton($net);
  if ($ipb === false || $netb === false) return false;
  if (strlen($ipb) !== strlen($netb)) return false; // beda keluarga (v4/v6)
  $bits = (int)$bits;
  $maxBits = strlen($ipb) * 8;
  if ($bits < 0 || $bits > $maxBits) return false;
  $bytes = intdiv($bits, 8);
  $rem   = $bits % 8;
  if ($bytes > 0 && strncmp($ipb, $netb, $bytes) !== 0) return false;
  if ($rem > 0) {
    $mask = chr((0xff << (8 - $rem)) & 0xff);
    if ((ord($ipb[$bytes]) & ord($mask)) !== (ord($netb[$bytes]) & ord($mask))) return false;
  }
  return true;
}

function bf_is_trusted_proxy($ip) {
  foreach (bf_cfg('trusted_proxies') as $t) {
    if (bf_ip_matches($ip, $t)) return true;
  }
  return false;
}

function client_ip() {
  $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
  $trusted = bf_cfg('trusted_proxies');
  if (empty($trusted)) return substr($remote, 0, 45);         // tidak percaya XFF
  if (!bf_is_trusted_proxy($remote)) return substr($remote, 0, 45); // peer bukan proxy tepercaya

  $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
  if ($xff === '') return substr($remote, 0, 45);
  $parts = array_map('trim', explode(',', $xff));
  // Telusuri dari KANAN (paling dekat server) ke kiri; ambil IP pertama yang
  // BUKAN proxy tepercaya — itulah klien asli. Entri di kiri bisa dipalsukan.
  for ($i = count($parts) - 1; $i >= 0; $i--) {
    $cand = $parts[$i];
    if ($cand === '' || @inet_pton($cand) === false) continue;
    if (!bf_is_trusted_proxy($cand)) return substr($cand, 0, 45);
  }
  return substr($remote, 0, 45);
}

/* ============================================================
   Koneksi "diam" untuk guard di endpoint tanpa db() (session/logout).
   Mengembalikan null bila gagal (fail-open) agar status login tetap jalan
   saat DB sedang down.
   ============================================================ */
function bf_pdo_quiet() {
  try {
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
    return new PDO(
      "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
      DB_USER, DB_PASS, $opt
    );
  } catch (Exception $e) {
    error_log('SMT bf_pdo_quiet: ' . $e->getMessage());
    return null;
  }
}

/* ============================================================
   Pengecekan blokir — dipanggil di SETIAP request (via db() dan di
   session.php/logout.php). Menolak dengan 403 bila IP terblokir.
   Fail-open bila query error (agar error transien tidak mengunci semua user).
   ============================================================ */
function bf_is_blocked($pdo, $ip) {
  $q = $pdo->prepare("SELECT 1 FROM blocked_ips WHERE ip = ? LIMIT 1");
  $q->execute([$ip]);
  return (bool)$q->fetch();
}

function bf_guard($pdo = null) {
  if (PHP_SAPI === 'cli') return;                 // CLI (setup/test) tidak diguard
  if ($pdo === null) { $pdo = bf_pdo_quiet(); if ($pdo === null) return; }
  $ip = client_ip();
  try {
    if (bf_is_blocked($pdo, $ip)) {
      json_out(['ok' => false, 'error' => 'Akses Anda sedang diblokir karena aktivitas mencurigakan. Hubungi administrator.'], 403);
    }
  } catch (Exception $e) {
    error_log('SMT bf_guard: ' . $e->getMessage()); // fail-open
  }
}

/* ============================================================
   Penghitung & audit
   ============================================================ */

/* Audit: catat satu percobaan apa adanya (ok = 1 berhasil, 0 gagal). */
function bf_log($pdo, $ip, $identifier, $ok, $now) {
  $pdo->prepare("INSERT INTO login_attempts (ip, identifier, ok, ts) VALUES (?, ?, ?, ?)")
      ->execute([$ip, $identifier, $ok ? 1 : 0, $now]);
  // Bersihkan log lama di luar masa retensi audit.
  $pdo->prepare("DELETE FROM login_attempts WHERE ts < ?")->execute([$now - (int)bf_cfg('retention')]);
}

/* Penghitung: tambah kegagalan per (ip, identifier) secara ATOMIK.
   Memakai INSERT ... ON DUPLICATE KEY UPDATE (butuh UNIQUE(ip,identifier))
   sehingga aman terhadap banyak request bersamaan (tidak ada read-modify-write
   di PHP). Jendela yang kedaluwarsa otomatis di-reset ke 1. */
function bf_increment($pdo, $ip, $identifier, $now) {
  $cut = $now - (int)bf_cfg('window');
  $st = $pdo->prepare(
    "INSERT INTO rate_limits (ip, identifier, fail_count, window_start, updated_at)
     VALUES (?, ?, 1, ?, ?)
     ON DUPLICATE KEY UPDATE
       fail_count   = IF(window_start <= ?, 1, fail_count + 1),
       window_start = IF(window_start <= ?, ?, window_start),
       updated_at   = ?"
  );
  $st->execute([$ip, $identifier, $now, $now,  $cut, $cut, $now, $now]);
  // Bersihkan baris penghitung yang jendelanya sudah lewat (hemat tabel).
  $pdo->prepare("DELETE FROM rate_limits WHERE window_start <= ?")->execute([$cut]);
}

/* Evaluasi apakah IP harus diblokir sekarang. Mengembalikan true bila diblokir.
   Dasar penghitungan = rate_limits (yang di-reset saat unblock), BUKAN log audit. */
function bf_evaluate_and_block($pdo, $ip, $now) {
  $cut = $now - (int)bf_cfg('window');

  // (A) Aturan spec: jumlah identifier berbeda yang masing-masing gagal >= ambang.
  $qa = $pdo->prepare(
    "SELECT COUNT(*) AS c FROM rate_limits
     WHERE ip = ? AND window_start > ? AND fail_count >= ?"
  );
  $qa->execute([$ip, $cut, (int)bf_cfg('fails_per_id')]);
  $distinct = (int)$qa->fetch()['c'];

  // (B) Aturan adaptasi: total kegagalan dari IP dalam jendela.
  $qb = $pdo->prepare(
    "SELECT COALESCE(SUM(fail_count), 0) AS s FROM rate_limits
     WHERE ip = ? AND window_start > ?"
  );
  $qb->execute([$ip, $cut]);
  $total = (int)$qb->fetch()['s'];

  $block = false; $reason = '';
  $minDistinct = (int)bf_cfg('distinct');
  $ipThreshold = (int)bf_cfg('ip_threshold');

  if ($minDistinct > 0 && $distinct >= $minDistinct) {
    $block = true;
    $reason = "$distinct identifier gagal >= " . (int)bf_cfg('fails_per_id') . "x dalam jendela";
  } elseif ($ipThreshold > 0 && $total >= $ipThreshold) {
    $block = true;
    $reason = "$total kegagalan login dari IP dalam jendela";
  }

  if ($block) {
    // Idempoten: blokir ulang tidak menggandakan baris; created_at awal dipertahankan.
    $pdo->prepare(
      "INSERT INTO blocked_ips (ip, reason, created_at) VALUES (?, ?, ?)
       ON DUPLICATE KEY UPDATE reason = VALUES(reason)"
    )->execute([$ip, substr($reason, 0, 255), $now]);
    return true;
  }
  return false;
}

/* Reset penghitung untuk 1 IP (dipakai saat login berhasil). */
function bf_reset_ip($pdo, $ip) {
  $pdo->prepare("DELETE FROM rate_limits WHERE ip = ?")->execute([$ip]);
}

/* Unblock di level aplikasi: hapus dari blocked_ips + reset rate_limits.
   (Trigger DB juga mereset rate_limits bila baris blocked_ips dihapus manual.) */
function bf_unblock($pdo, $ip) {
  $pdo->prepare("DELETE FROM blocked_ips WHERE ip = ?")->execute([$ip]);
  $pdo->prepare("DELETE FROM rate_limits WHERE ip = ?")->execute([$ip]);
}
