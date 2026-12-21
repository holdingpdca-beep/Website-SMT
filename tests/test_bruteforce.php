<?php
/* ============================================================
   SMT JEWELRY — Test proteksi brute-force (skenario blokir & unblock)
   ------------------------------------------------------------
   Jalankan:  php tests/test_bruteforce.php
   Butuh MySQL/MariaDB (XAMPP) berjalan. Memakai IP dokumentasi
   RFC 5737 (203.0.113.x / 198.51.100.x) sehingga TIDAK menyentuh
   data nyata. Membersihkan baris test sebelum & sesudah.
   Ambang di-override di memori (bf_set_override) — tidak mengubah
   konfigurasi produksi.
   ============================================================ */

if (PHP_SAPI !== 'cli') { exit("Hanya untuk CLI.\n"); }

require_once __DIR__ . '/../api/bruteforce.php'; // menarik config.php

/* ---------- Mini framework assert ---------- */
$PASS = 0; $FAIL = 0;
function check($cond, $label) {
  global $PASS, $FAIL;
  if ($cond) { $PASS++; echo "  [PASS] $label\n"; }
  else       { $FAIL++; echo "  [FAIL] $label\n"; }
}
function section($t) { echo "\n== $t ==\n"; }

/* ---------- Koneksi ---------- */
$pdo = bf_pdo_quiet();
if ($pdo === null) {
  fwrite(STDERR, "GAGAL konek DB. Pastikan MySQL/MariaDB (XAMPP) berjalan & database '" . DB_NAME . "' ada.\n");
  fwrite(STDERR, "Jalankan dulu:  php api/setup.php\n");
  exit(1);
}

/* ---------- Pastikan skema ada (idempoten) ---------- */
$pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45), identifier VARCHAR(190) NULL,
  ok TINYINT DEFAULT 0, ts INT, INDEX (ip, ts), INDEX (identifier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$hasId = (int)$pdo->query("SELECT COUNT(*) AS c FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name='login_attempts' AND column_name='identifier'")->fetch()['c'];
if (!$hasId) $pdo->exec("ALTER TABLE login_attempts ADD COLUMN identifier VARCHAR(190) NULL AFTER ip");
$pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
  id INT AUTO_INCREMENT PRIMARY KEY, ip VARCHAR(45) NOT NULL, identifier VARCHAR(190) NOT NULL,
  fail_count INT NOT NULL DEFAULT 0, window_start INT NOT NULL, updated_at INT NOT NULL,
  UNIQUE KEY uq_ip_identifier (ip, identifier), INDEX idx_rl_ip_win (ip, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS blocked_ips (
  ip VARCHAR(45) PRIMARY KEY, reason VARCHAR(255), created_at INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
try {
  $pdo->exec("DROP TRIGGER IF EXISTS trg_blocked_ips_unblock");
  $pdo->exec("CREATE TRIGGER trg_blocked_ips_unblock AFTER DELETE ON blocked_ips
              FOR EACH ROW DELETE FROM rate_limits WHERE ip = OLD.ip");
} catch (Exception $e) { /* privilege trigger mungkin tak ada; diuji kondisional */ }

$hasTrigger = (int)$pdo->query("SELECT COUNT(*) AS c FROM information_schema.triggers
  WHERE trigger_schema = DATABASE() AND trigger_name = 'trg_blocked_ips_unblock'")->fetch()['c'] > 0;

/* ---------- Util test ---------- */
function cleanup($pdo) {
  foreach (['blocked_ips', 'rate_limits', 'login_attempts'] as $t) {
    $pdo->exec("DELETE FROM `$t` WHERE ip LIKE '203.0.113.%' OR ip LIKE '198.51.100.%'");
  }
}
function rl_count($pdo, $ip) {
  $q = $pdo->prepare("SELECT COUNT(*) AS c FROM rate_limits WHERE ip = ?");
  $q->execute([$ip]); return (int)$q->fetch()['c'];
}
cleanup($pdo);

try {
  /* ============================================================
     SKENARIO 1 — Blokir berbasis TOTAL kegagalan IP (aturan adaptasi)
     ============================================================ */
  section("Skenario 1: blokir berbasis total kegagalan IP (ambang IP = 3)");
  bf_reset_override();
  bf_set_override(['window' => 100, 'distinct' => 99, 'fails_per_id' => 3, 'ip_threshold' => 3]);
  $ip1 = '203.0.113.10'; $now = time();
  bf_increment($pdo, $ip1, 'admin', $now);
  check(!bf_evaluate_and_block($pdo, $ip1, $now), '1x gagal: belum diblokir');
  bf_increment($pdo, $ip1, 'admin', $now);
  check(!bf_evaluate_and_block($pdo, $ip1, $now), '2x gagal: belum diblokir');
  bf_increment($pdo, $ip1, 'admin', $now);
  check(bf_evaluate_and_block($pdo, $ip1, $now), '3x gagal: DIBLOKIR');
  check(bf_is_blocked($pdo, $ip1), 'IP tercatat di blocked_ips');

  /* ============================================================
     SKENARIO 2 — Blokir berbasis >=3 IDENTIFIER berbeda (aturan spec)
     ============================================================ */
  section("Skenario 2: blokir >=3 identifier berbeda x >=3 gagal (aturan spec)");
  bf_reset_override();
  bf_set_override(['window' => 100, 'distinct' => 3, 'fails_per_id' => 3, 'ip_threshold' => 999999]);
  $ip2 = '203.0.113.11'; $now = time();
  foreach (['nikA', 'nikB'] as $u) { for ($i = 0; $i < 3; $i++) bf_increment($pdo, $ip2, $u, $now); }
  check(!bf_evaluate_and_block($pdo, $ip2, $now), '2 identifier x3 gagal: belum diblokir');
  bf_increment($pdo, $ip2, 'nikC', $now);
  bf_increment($pdo, $ip2, 'nikC', $now);
  check(!bf_evaluate_and_block($pdo, $ip2, $now), 'identifier ke-3 baru 2x gagal: belum diblokir');
  bf_increment($pdo, $ip2, 'nikC', $now);
  check(bf_evaluate_and_block($pdo, $ip2, $now), '3 identifier x3 gagal: DIBLOKIR');

  /* ============================================================
     SKENARIO 3 — Unblock (bf_unblock) → langsung bisa akses + reset counter
     ============================================================ */
  section("Skenario 3: unblock via bf_unblock() mereset & memberi akses lagi");
  bf_reset_override();
  bf_set_override(['window' => 100, 'distinct' => 99, 'ip_threshold' => 3]);
  bf_unblock($pdo, $ip1);
  check(!bf_is_blocked($pdo, $ip1), 'setelah unblock: IP tidak lagi terblokir (langsung bisa akses)');
  check(rl_count($pdo, $ip1) === 0, 'setelah unblock: rate_limits IP direset (0 baris)');
  $now = time();
  bf_increment($pdo, $ip1, 'admin', $now);
  check(!bf_evaluate_and_block($pdo, $ip1, $now), '1x gagal setelah unblock: tidak langsung terblokir kembali');

  /* ============================================================
     SKENARIO 4 — Unblock via DELETE mentah memicu trigger reset rate_limits
     ============================================================ */
  section("Skenario 4: DELETE baris blocked_ips memicu trigger reset rate_limits");
  if ($hasTrigger) {
    bf_reset_override();
    bf_set_override(['window' => 100, 'distinct' => 99, 'ip_threshold' => 1]);
    $ip4 = '203.0.113.12'; $now = time();
    bf_increment($pdo, $ip4, 'admin', $now);
    bf_evaluate_and_block($pdo, $ip4, $now);
    check(bf_is_blocked($pdo, $ip4), 'IP terblokir (prasyarat)');
    check(rl_count($pdo, $ip4) > 0, 'rate_limits terisi (prasyarat)');
    $pdo->prepare("DELETE FROM blocked_ips WHERE ip = ?")->execute([$ip4]); // hapus manual
    check(!bf_is_blocked($pdo, $ip4), 'setelah DELETE: tidak terblokir');
    check(rl_count($pdo, $ip4) === 0, 'trigger: rate_limits ikut direset otomatis');
  } else {
    echo "  [SKIP] trigger tidak terpasang (butuh privilege TRIGGER). bf_unblock() tetap menanganinya.\n";
  }

  /* ============================================================
     SKENARIO 5 — Kegagalan di LUAR jendela waktu tidak dihitung
     ============================================================ */
  section("Skenario 5: kegagalan di luar jendela waktu tidak dihitung");
  bf_reset_override();
  bf_set_override(['window' => 100, 'distinct' => 99, 'ip_threshold' => 3]);
  $ip5 = '203.0.113.13'; $old = time() - 1000; // jauh di luar jendela 100 detik
  bf_increment($pdo, $ip5, 'admin', $old);
  bf_increment($pdo, $ip5, 'admin', $old);
  bf_increment($pdo, $ip5, 'admin', $old);
  check(!bf_evaluate_and_block($pdo, $ip5, time()), '3x gagal lama (>jendela): tidak memicu blokir');

  /* ============================================================
     SKENARIO 6 — X-Forwarded-For hanya dipercaya dari proxy tepercaya
     ============================================================ */
  section("Skenario 6: X-Forwarded-For hanya dipercaya dari proxy tepercaya");
  $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
  $_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 5.6.7.8';
  bf_reset_override(); bf_set_override(['trusted_proxies' => []]);
  check(client_ip() === '203.0.113.9', 'tanpa proxy tepercaya: XFF diabaikan (pakai REMOTE_ADDR)');

  bf_set_override(['trusted_proxies' => ['203.0.113.9']]);
  check(client_ip() === '5.6.7.8', 'peer = proxy tepercaya: ambil IP non-proxy paling kanan di XFF');

  $_SERVER['REMOTE_ADDR'] = '198.51.100.7';
  bf_set_override(['trusted_proxies' => ['203.0.113.9']]);
  check(client_ip() === '198.51.100.7', 'peer BUKAN proxy tepercaya: XFF (spoof) diabaikan');

  $_SERVER['REMOTE_ADDR'] = '10.1.2.3';
  $_SERVER['HTTP_X_FORWARDED_FOR'] = '9.9.9.9';
  bf_set_override(['trusted_proxies' => ['10.0.0.0/8']]);
  check(client_ip() === '9.9.9.9', 'proxy tepercaya dikenali via CIDR (10.0.0.0/8)');

} catch (Exception $e) {
  echo "\n[ERROR] Exception: " . $e->getMessage() . "\n";
  $FAIL++;
}

/* ---------- Bersihkan & ringkas ---------- */
bf_reset_override();
cleanup($pdo);

echo "\n==================================================\n";
echo "HASIL: $PASS lulus, $FAIL gagal.\n";
echo "==================================================\n";
exit($FAIL === 0 ? 0 : 1);
