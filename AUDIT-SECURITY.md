# Audit Keamanan & Kesiapan Go-Live — Website SMT / VOLARY

| | |
|---|---|
| **Tanggal audit** | 7 Desember 2026 |
| **Commit** | `2e17697` (branch `main`) |
| **Cakupan** | Seluruh source di repo: `api/*.php`, `js/*.js`, `*.html`, dokumen & aset yang ikut ter-commit |
| **Metode** | Review kode manual (static review). Belum ada uji penetrasi pada server yang berjalan. |
| **Stack** | HTML/CSS/JS statis + PHP (PDO) + MySQL, dijalankan di XAMPP |

> ⚠️ **File ini jangan ikut di-upload ke server produksi.** Isinya menjelaskan celah yang ada.

---

## Ringkasan

| Severity | Jumlah | Arti |
|---|---|---|
| 🔴 **Critical** | 3 | Bisa langsung dieksploitasi tanpa keahlian khusus. **Wajib diperbaiki sebelum go-live.** |
| 🟠 **High** | 5 | Dampak besar (ambil alih admin / merusak website untuk semua pengunjung). **Wajib diperbaiki sebelum go-live.** |
| 🟡 **Medium** | 9 | Memperlemah pertahanan / membocorkan informasi. Sebaiknya diperbaiki sebelum go-live. |
| 🔵 **Low** | 8 | Hardening & kerapian. Bisa dijadwalkan setelah go-live. |

**Kesimpulan: website BELUM SIAP go-live.** Masalah paling serius: password admin default `admin123` yang ditulis di halaman login, konfigurasi MySQL `root` tanpa password, dan konten admin yang dirender tanpa escaping (stored XSS) sehingga siapa pun yang masuk ke admin bisa menyuntikkan script ke semua pengunjung.

**Hal yang sudah baik:**
- Semua query SQL memakai prepared statement / query tetap → **tidak ditemukan SQL Injection**.
- Password admin disimpan sebagai hash (`password_hash` / `password_verify`).
- `session_regenerate_id(true)` saat login → mencegah session fixation.
- Password tidak ikut dikirim di endpoint publik `GET api/content.php`.
- Nama file upload diacak (`random_bytes`) dan ekstensi dibatasi whitelist (`png/jpg/webp/gif`) → upload webshell `.php` tidak bisa langsung.

---

## 🔴 CRITICAL

### C-1. Password admin default `admin123` otomatis dibuat & ditampilkan di halaman login
- **Lokasi:** [api/db.php:65-69](api/db.php#L65-L69), [admin.html:29](admin.html#L29), [PANDUAN.md](PANDUAN.md), [SETUP-XAMPP.md](SETUP-XAMPP.md), [bukaan.txt](bukaan.txt)
- **Masalah:** Saat database pertama kali dibuat, password admin di-seed ke `admin123`. Halaman login sendiri menulis *"Password default: **admin123**"*. Tidak ada paksaan ganti password saat login pertama.
- **Dampak:** Siapa pun yang membuka `/admin.html` bisa login dan mengubah/menghapus seluruh isi website, mengganti nomor WhatsApp (penipuan pelanggan), atau menyuntikkan script (lihat H-1).
- **Perbaikan:**
  1. Hapus teks "Password default: admin123" dari `admin.html`.
  2. Jangan seed password tetap. Ambil dari environment / file konfigurasi di luar webroot, atau generate password acak saat setup dan tampilkan sekali di CLI.
  3. Ganti password di server produksi **sebelum** website dibuka ke publik; minimal 12 karakter.
  4. Hapus semua penyebutan `admin123` dari dokumen yang ikut di-deploy.

### C-2. MySQL memakai user `root` tanpa password
- **Lokasi:** [api/config.php:11-12](api/config.php#L11-L12), [SETUP-XAMPP.md](SETUP-XAMPP.md)
- **Masalah:** Aplikasi konek sebagai `root` dengan password kosong. Aplikasi juga menjalankan `CREATE DATABASE` di setiap request ([api/db.php:21-22](api/db.php#L21-L22)) sehingga *butuh* hak root.
- **Dampak:** Jika port MySQL (3306) atau phpMyAdmin terjangkau dari luar, database (dan semua database lain di server) bisa diambil alih tanpa password. Bila ada celah lain di aplikasi, penyerang langsung memiliki hak penuh atas MySQL (termasuk `SELECT ... INTO OUTFILE` untuk menulis file ke server).
- **Perbaikan:**
  1. Set password kuat untuk `root`.
  2. Buat user khusus aplikasi dengan hak minimal:
     ```sql
     CREATE DATABASE smt_jewelry CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
     CREATE USER 'smt_app'@'localhost' IDENTIFIED BY '<password-acak-panjang>';
     GRANT SELECT, INSERT, UPDATE ON smt_jewelry.* TO 'smt_app'@'localhost';
     ```
  3. Pindahkan pembuatan database/tabel ke skrip setup sekali jalan (bukan di setiap request).
  4. MySQL bind ke `127.0.0.1` saja; tutup port 3306 di firewall.
  5. Simpan kredensial di luar webroot / environment variable, bukan di file yang ikut di-commit.

### C-3. Deployment memakai XAMPP apa adanya (phpMyAdmin & halaman default terbuka)
- **Lokasi:** [SETUP-XAMPP.md](SETUP-XAMPP.md) bagian 6–7
- **Masalah:** Panduan mengarahkan deploy ke `htdocs` XAMPP dan membuka port 80 di firewall. XAMPP adalah paket **pengembangan**: secara default phpMyAdmin (`/phpmyadmin`) aktif dengan login `root` tanpa password, `/dashboard`, `phpinfo`, directory listing aktif, `display_errors=On`.
- **Dampak:** Penyerang di jaringan (atau internet, bila di-expose) bisa langsung membuka phpMyAdmin dan mengendalikan database, bahkan menulis file ke server.
- **Perbaikan:** Untuk produksi gunakan hosting / server Apache+PHP+MySQL yang di-hardening (bukan XAMPP). Bila terpaksa XAMPP: hapus/batasi `/phpmyadmin` hanya ke `127.0.0.1`, hapus folder `htdocs/dashboard`, `display_errors=Off`, `expose_php=Off`, set password MySQL, nonaktifkan `Options Indexes`.

---

## 🟠 HIGH

### H-1. Stored XSS — semua konten admin dirender via `innerHTML` tanpa escaping
- **Lokasi:** [js/main.js](js/main.js) (hampir semua fungsi render, mis. baris 17, 26-29, 42, 98, 122-125, 140, 153-165, 209, 231-242, 299-303), [js/common.js:101-103](js/common.js#L101-L103), [js/common.js:122](js/common.js#L122), [js/common.js:144](js/common.js#L144), [js/admin.js](js/admin.js) (`txt2()`/`txt()` baris 525-539, preview `inpImage` baris 544-557)
- **Masalah:** Nilai dari database (`t(p.name)`, `t(h.title)`, `f.icon`, `s.maps`, `data.brand.whatsapp`, URL gambar di `style="background-image:url('...')"`, dll.) langsung dimasukkan ke template string lalu ke `innerHTML`. Contoh:
  - Nama produk `<img src=x onerror=alert(document.cookie)>` → dieksekusi di browser setiap pengunjung.
  - Field `maps` toko berisi `javascript:...` → dijalankan saat pengunjung klik "Lihat di Peta".
  - URL gambar berisi `')"><script>...` → keluar dari atribut `style`.
  - `<textarea>${value}</textarea>` di admin tidak di-escape → `</textarea><script>` jalan di panel admin.
- **Dampak:** Siapa pun yang bisa menulis konten (via C-1, H-2, H-3 atau file Restore JSON yang dimanipulasi) dapat menjalankan JavaScript di browser **semua pengunjung**: redirect ke situs phishing, mengganti nomor WA/rekening, mencuri session admin.
- **Perbaikan:**
  1. Buat satu helper escape dan pakai di setiap interpolasi teks:
     ```js
     const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
     ```
     Lalu `${esc(t(p.name))}`, termasuk di `textarea`, `data-c="..."`, `alt="..."`.
  2. Validasi URL (gambar, maps, logo) — hanya izinkan `https:`, `http:`, path relatif `uploads/...`, atau `data:image/`:
     ```js
     const safeUrl = u => /^(https?:\/\/|uploads\/|assets\/|data:image\/)/i.test(u || "") ? u : "";
     ```
  3. Nomor WhatsApp: simpan & render hanya digit (`replace(/\D/g, "")`) — sudah dilakukan di widget kontak, belum di footer & halaman produk.
  4. Validasi juga di server (`api/content.php`) sebagai lapisan kedua.
  5. Tambahkan Content-Security-Policy (lihat M-4).

### H-2. CSRF — endpoint admin tanpa token & `reset.php` bisa dipicu lewat GET
- **Lokasi:** [api/reset.php](api/reset.php), [api/password.php](api/password.php), [api/content.php:19-31](api/content.php#L19-L31), [api/upload.php](api/upload.php), [api/config.php:43-47](api/config.php#L43-L47)
- **Masalah:**
  - `reset.php` dan `password.php` **tidak mengecek method**; `reset.php` bisa dipanggil cukup dengan membuka URL (`GET`). Cookie sesi ikut terkirim pada navigasi top-level walau dengan SameSite=Lax.
  - `body_json()` membaca `php://input` tanpa memeriksa `Content-Type`, sehingga form HTML biasa dengan `enctype="text/plain"` bisa mengirim JSON valid ke `password.php` / `content.php`.
  - Tidak ada token CSRF, tidak ada pengecekan `Origin`/`Referer`.
- **Dampak:** Admin yang sedang login lalu membuka link/halaman jahat dapat tanpa sadar: me-reset seluruh konten, **mengganti password admin** (ambil alih akun), atau menimpa konten dengan payload XSS.
- **Perbaikan:**
  1. Wajibkan `POST` di semua endpoint yang mengubah data (`reset.php`, `password.php`).
  2. Tolak request yang `Content-Type`-nya bukan `application/json` (memaksa preflight CORS).
  3. Tambahkan token CSRF: buat `$_SESSION['csrf']` saat login, kirim ke frontend lewat `session.php`, wajibkan header `X-CSRF-Token` di setiap POST, cek dengan `hash_equals`.
  4. Set cookie sesi `SameSite=Strict` (lihat M-2).

### H-3. Tidak ada proteksi brute-force pada login, password minimal hanya 4 karakter
- **Lokasi:** [api/login.php](api/login.php), [api/password.php:9](api/password.php#L9), [js/admin.js:471](js/admin.js#L471)
- **Masalah:** Login tanpa username, tanpa batas percobaan, tanpa delay, tanpa CAPTCHA, dan mengembalikan HTTP 200 meski gagal. Password baru cukup 4 karakter.
- **Dampak:** Password admin bisa ditebak otomatis (ribuan percobaan/menit).
- **Perbaikan:** Batasi percobaan per IP (mis. 5 gagal → kunci 15 menit; simpan di tabel `login_attempts`), tambahkan `sleep(1)` saat gagal, balas `401`. Naikkan minimum password ke 12 karakter. Pertimbangkan membatasi akses `/admin.html` dan `/api/` admin berdasarkan IP kantor / VPN / HTTP Basic Auth tambahan di Apache.

### H-4. File internal & dokumen sensitif ikut di webroot dan di repo
- **Lokasi:** [bukaan.txt](bukaan.txt), [PANDUAN.md](PANDUAN.md), [SETUP-XAMPP.md](SETUP-XAMPP.md), `Cara Buka/Screenshot ...png`, `ChatGPT Image ....png` (1,9 MB), `Logo SMT-5-04.png`, `foto/`, [api/default-content.json](api/default-content.json), folder `.git/`
- **Masalah:** Semua file ini akan bisa diunduh publik jika folder di-copy utuh ke server. `bukaan.txt` berisi transkrip percakapan dengan path lokal (`C:\Users\USER\Documents\PDCA\...`) dan password default. Folder `.git` (bila ikut ter-copy) memungkinkan seluruh source & riwayat diunduh.
- **Dampak:** Kebocoran informasi internal, struktur aplikasi, dan kredensial default yang memudahkan serangan C-1.
- **Perbaikan:** Buat daftar file yang di-deploy (whitelist): `*.html`, `css/`, `js/`, `assets/`, `api/*.php`, `uploads/`, logo yang dipakai. Jangan deploy `.git`, `*.md`, `*.txt`, screenshot, `foto/` yang tidak dipakai. Tambahkan di Apache:
  ```apache
  RedirectMatch 404 /\.git
  <FilesMatch "\.(md|txt|json|log|sql)$">
    Require all denied
  </FilesMatch>
  ```
  Hapus `bukaan.txt` dari repo.

### H-5. Tidak ada HTTPS
- **Lokasi:** Konfigurasi deployment ([SETUP-XAMPP.md](SETUP-XAMPP.md) memakai `http://`)
- **Masalah:** Password admin dan cookie sesi dikirim dalam plaintext.
- **Dampak:** Siapa pun di jaringan yang sama (Wi-Fi kantor/toko, ISP) bisa menyadap password admin & membajak sesi.
- **Perbaikan:** Wajib HTTPS (Let's Encrypt / sertifikat hosting), redirect semua HTTP → HTTPS, aktifkan HSTS, cookie sesi `Secure`.

---

## 🟡 MEDIUM

### M-1. Pesan error database bocor ke klien
- **Lokasi:** [api/db.php:24](api/db.php#L24), [api/db.php:31](api/db.php#L31), [api/content.php:28](api/content.php#L28)
- **Masalah:** `$e->getMessage()` dikirim ke browser (bisa berisi host, nama user DB, nama database, struktur query).
- **Perbaikan:** Kirim pesan generik ke klien, tulis detail ke `error_log()`.

### M-2. Cookie sesi tanpa flag `HttpOnly` / `Secure` / `SameSite`, tanpa timeout
- **Lokasi:** [api/config.php:17-19](api/config.php#L17-L19)
- **Masalah:** Default PHP: `session.cookie_httponly=0`, `secure=0`, tanpa `SameSite`. Tidak ada batas idle/absolut sesi admin. Logout tidak dilindungi CSRF (minor).
- **Dampak:** Bila ada XSS (H-1), cookie sesi admin bisa dicuri via `document.cookie`.
- **Perbaikan:** Sebelum `session_start()`:
  ```php
  session_set_cookie_params([
    'lifetime' => 0, 'path' => '/', 'secure' => true,
    'httponly' => true, 'samesite' => 'Strict',
  ]);
  ini_set('session.use_strict_mode', 1);
  ```
  Tambahkan timeout idle (mis. 30 menit) dengan menyimpan `$_SESSION['last']` dan cek di `require_auth()`.

### M-3. Validasi upload hanya berdasarkan prefix data-URL; folder dibuat `0777`
- **Lokasi:** [api/upload.php:19-41](api/upload.php#L19-L41)
- **Masalah:**
  - Isi file tidak diverifikasi sebagai gambar (hanya prefix `data:image/png;base64,`) → bisa menyimpan file sembarang (HTML/polyglot) berekstensi gambar.
  - `base64_decode` dijalankan **sebelum** cek ukuran dan tanpa mode strict; tidak ada batas jumlah upload → disk bisa dipenuhi.
  - `mkdir(..., 0777)` → folder world-writable.
  - Tidak ada `.htaccess` di `uploads/` untuk mematikan eksekusi script (pertahanan berlapis bila ekstensi lolos atau konfigurasi Apache berubah).
- **Perbaikan:** Cek `strlen($img)` sebelum decode, `base64_decode(..., true)`, verifikasi dengan `getimagesizefromstring()` / `finfo` dan cocokkan MIME dengan ekstensi; idealnya re-encode via GD. `mkdir(..., 0755)`. Tambahkan `uploads/.htaccess`:
  ```apache
  php_flag engine off
  Options -Indexes -ExecCGI
  RemoveHandler .php .phtml .php5 .phar
  <FilesMatch "\.(php|phtml|phar|html?|svg|js)$">
    Require all denied
  </FilesMatch>
  Header set X-Content-Type-Options nosniff
  ```

### M-4. Tidak ada security header HTTP
- **Lokasi:** Semua halaman (tidak ada `.htaccess` maupun `header()` keamanan)
- **Masalah:** Tidak ada `Content-Security-Policy`, `X-Frame-Options` (admin bisa di-iframe → clickjacking), `X-Content-Type-Options`, `Referrer-Policy`, `Strict-Transport-Security`, `Permissions-Policy`.
- **Perbaikan:** `.htaccess` di root (sesuaikan CSP setelah inline `onclick` di admin dipindah ke `addEventListener`):
  ```apache
  Header always set X-Frame-Options "DENY"
  Header always set X-Content-Type-Options "nosniff"
  Header always set Referrer-Policy "strict-origin-when-cross-origin"
  Header always set Permissions-Policy "camera=(), microphone=(), geolocation=()"
  Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
  Header always set Content-Security-Policy "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
  ```
  Catatan: `<script>smtBoot(...)</script>` inline di setiap HTML dan `onclick="..."` di admin perlu dipindah ke file `.js` agar `script-src 'self'` bisa dipakai tanpa `'unsafe-inline'`.

### M-5. `api/content.php` menerima JSON apa pun tanpa validasi skema & tanpa batas ukuran
- **Lokasi:** [api/content.php:19-31](api/content.php#L19-L31), [api/db.php:80-85](api/db.php#L80-L85), restore di [js/admin.js:489-503](js/admin.js#L489-L503)
- **Masalah:** Seluruh konten website ditimpa oleh body request apa pun (asal array tidak kosong). Restore JSON di admin juga langsung di-`Object.assign` tanpa validasi. Satu request salah/jahat (atau file backup yang rusak) bisa merusak seluruh website.
- **Perbaikan:** Validasi struktur minimal (key wajib: `brand`, `hero`, `products`, `stores`, ... bertipe benar), batasi ukuran body (mis. 1 MB), sanitasi URL & nomor WA di server.

### M-6. Tidak ada riwayat versi / backup otomatis konten
- **Lokasi:** [api/db.php:80-85](api/db.php#L80-L85), [api/reset.php](api/reset.php)
- **Masalah:** Konten disimpan di satu baris (`site_content.id=1`) dan selalu di-overwrite. Tombol "Reset ke Awal" langsung mengganti semua konten dengan data contoh. Tidak ada undo.
- **Dampak:** Kesalahan admin, CSRF (H-2), atau penyerang bisa menghilangkan seluruh konten tanpa bisa dipulihkan.
- **Perbaikan:** Simpan setiap perubahan sebagai baris baru (tabel `site_content_history` dengan `updated_at`), sediakan restore versi sebelumnya. Jadwalkan backup database + folder `uploads/` harian (mysqldump + cron) dan simpan di lokasi terpisah.

### M-7. Satu akun admin bersama, tanpa username & tanpa audit log
- **Lokasi:** [api/login.php](api/login.php), [api/db.php:65-69](api/db.php#L65-L69)
- **Masalah:** Hanya ada satu password bersama. Tidak bisa diketahui siapa yang mengubah apa dan kapan; mencabut akses satu orang berarti ganti password untuk semua.
- **Perbaikan (minimal):** Catat log setiap login (berhasil/gagal, IP, waktu) dan setiap simpan konten. Jangka menengah: akun per-user (username + password).

### M-8. Directory listing & akses langsung ke file sistem
- **Lokasi:** `uploads/`, `api/`, `assets/`, `foto/`
- **Masalah:** Tanpa `Options -Indexes`, Apache (XAMPP default) menampilkan daftar file. `api/default-content.json` juga bisa diunduh langsung. `api/config.php`/`db.php` bisa dipanggil langsung (tidak berbahaya saat ini, tapi `db.php` akan memicu koneksi/`CREATE`).
- **Perbaikan:** `Options -Indexes` di root `.htaccess`; tolak akses langsung ke `config.php`, `db.php`, `*.json` di folder `api/`:
  ```apache
  <FilesMatch "^(config|db)\.php$|\.json$">
    Require all denied
  </FilesMatch>
  ```
  Lebih baik lagi: pindahkan `config.php`, `db.php`, `default-content.json` ke luar webroot.

### M-9. `display_errors` tidak dimatikan di level aplikasi
- **Lokasi:** [api/config.php:15](api/config.php#L15)
- **Masalah:** Hanya `error_reporting` yang diatur (warning disembunyikan, bukan dimatikan tampilannya). Pada XAMPP `display_errors=On`, error lain bisa tampil beserta path file server sebelum shutdown handler berjalan.
- **Perbaikan:** `ini_set('display_errors', '0'); ini_set('log_errors', '1');` dan set di `php.ini` produksi.

---

## 🔵 LOW

### L-1. Database & tabel dibuat ulang (`CREATE ... IF NOT EXISTS`) di setiap request
- **Lokasi:** [api/db.php:19-51](api/db.php#L19-L51)
- **Masalah:** Setiap request publik membuka 2 koneksi MySQL dan menjalankan DDL + 2 `SELECT COUNT`. Memaksa user DB punya hak `CREATE` (lihat C-2) dan menambah beban.
- **Perbaikan:** Pindahkan ke skrip `setup.php` sekali jalan (lalu hapus/proteksi), koneksi langsung ke `DB_NAME`.

### L-2. Link `target="_blank"` tanpa `rel="noopener noreferrer"`
- **Lokasi:** [js/common.js:144](js/common.js#L144), [js/main.js:164](js/main.js#L164), [js/main.js:242](js/main.js#L242)
- **Perbaikan:** Tambahkan `rel="noopener noreferrer"` (browser modern sudah default noopener, tapi tetap praktik baik terutama untuk link `maps` yang bisa diisi URL bebas).

### L-3. Flag login di `sessionStorage` tidak bermakna
- **Lokasi:** [js/admin.js:65](js/admin.js#L65), [js/data.js:8](js/data.js#L8)
- **Masalah:** `SMT_AUTH` di `sessionStorage` hanya kosmetik; otorisasi sebenarnya di server (sudah benar). Kode lama berbasis `localStorage` (`loadData`, `saveData`, `resetData` di `js/data.js`) masih tersisa dan membingungkan.
- **Perbaikan:** Hapus kode localStorage yang tidak dipakai agar tidak ada yang salah mengira itu mekanisme keamanan.

### L-4. Password di-`trim()` saat diganti, tapi tidak saat login
- **Lokasi:** [api/password.php:8](api/password.php#L8) vs [api/login.php:11](api/login.php#L11)
- **Masalah:** Password berakhiran spasi akan tersimpan tanpa spasi, lalu login dengan password yang diketik persis gagal. Bisa membuat admin terkunci.
- **Perbaikan:** Jangan `trim()` password, atau trim di kedua tempat secara konsisten.

### L-5. Login gagal dibalas HTTP 200; tidak ada pembeda respons yang konsisten
- **Lokasi:** [api/login.php:22](api/login.php#L22)
- **Perbaikan:** Balas `401` agar mudah dimonitor (fail2ban / log analyzer).

### L-6. Resource pihak ketiga (Google Fonts) tanpa pertimbangan privasi
- **Lokasi:** Semua file `*.html` (`fonts.googleapis.com`)
- **Masalah:** IP pengunjung terkirim ke Google; bergantung pada ketersediaan pihak ketiga.
- **Perbaikan:** Self-host font di `assets/fonts/` (sekaligus menyederhanakan CSP), atau cantumkan di kebijakan privasi.

### L-7. Endpoint `session.php` & `logout.php` menerima method apa pun
- **Lokasi:** [api/logout.php](api/logout.php), [api/session.php](api/session.php)
- **Masalah:** Logout bisa dipicu via GET dari situs lain (logout CSRF — gangguan kecil).
- **Perbaikan:** Wajibkan `POST` untuk logout.

### L-8. Tidak ada pembatasan ukuran body request di level server
- **Lokasi:** Konfigurasi PHP/Apache
- **Perbaikan:** Set `post_max_size` (mis. 10M), `upload_max_filesize`, `LimitRequestBody` di Apache sesuai kebutuhan upload 6 MB.

---

## Checklist Kesiapan Go-Live (Non-Security)

| # | Item | Status | Catatan |
|---|---|---|---|
| 1 | Hosting produksi (bukan XAMPP lokal) + domain | ❌ | Lihat C-3 |
| 2 | SSL/HTTPS + redirect | ❌ | Lihat H-5 |
| 3 | Password admin produksi kuat & rahasia | ❌ | Lihat C-1 |
| 4 | User MySQL khusus aplikasi | ❌ | Lihat C-2 |
| 5 | Backup otomatis DB + `uploads/` & uji restore | ❌ | Lihat M-6 |
| 6 | Konten demo diganti konten asli | ⚠️ | `api/default-content.json` & `assets/*.svg` masih placeholder; cek nomor WA, alamat & jam toko, link maps (masih kosong) |
| 7 | Fitur demo/non-fungsional dihapus | ⚠️ | Tombol **ADD TO CART** hanya `alert('demo')` ([js/main.js:163](js/main.js#L163)); ikon search & tas tidak berfungsi ([js/common.js:87-88](js/common.js#L87-L88)); link "See All" `href="#"` ([js/main.js:281](js/main.js#L281), [js/main.js:289](js/main.js#L289)); "Filters ☰" tidak berfungsi |
| 8 | Halaman yang di-hold (Koleksi, Promosi, Journal) | ⚠️ | Masih bisa diakses langsung via URL (`collection.html`, `promotion.html`, `product.html`) — pastikan memang tampil "Coming Soon" atau blokir |
| 9 | SEO dasar | ❌ | Belum ada `<meta name="description">`, Open Graph, `favicon`, `robots.txt`, `sitemap.xml`. Konten dirender via JS → kurang optimal untuk crawler |
| 10 | `robots.txt` blokir `/admin.html` & `/api/` | ❌ | Tambahkan `Disallow: /admin.html` dan `Disallow: /api/`; tambah `<meta name="robots" content="noindex">` di `admin.html` |
| 11 | Halaman 404 kustom | ❌ | `ErrorDocument 404 /404.html` |
| 12 | Kebijakan privasi / syarat penggunaan | ❌ | Dibutuhkan bila memakai analytics / WhatsApp / font pihak ketiga (UU PDP) |
| 13 | Analytics & monitoring uptime | ❌ | Mis. Google Analytics/Plausible + UptimeRobot |
| 14 | Optimasi aset | ⚠️ | `ChatGPT Image ...png` 1,9 MB di repo; kompres gambar upload; aktifkan gzip/brotli & cache header untuk `css/js/assets` |
| 15 | Fallback saat server mati | ⚠️ | `smtBoot` diam-diam menampilkan data contoh bila API gagal ([js/api.js:102-115](js/api.js#L102-L115)) — pengunjung bisa melihat harga/alamat contoh. Pertimbangkan tampilkan pesan error |
| 16 | Uji lintas browser & mobile | ❓ | Belum diverifikasi dalam audit ini |
| 17 | Aksesibilitas dasar | ⚠️ | Tombol dot slideshow tanpa label, ikon tanpa `aria-label`, gambar sebagai `background-image` tanpa teks alternatif |
| 18 | Kunci file deploy (whitelist) | ❌ | Lihat H-4 |

---

## Urutan Perbaikan yang Disarankan

**Tahap 1 — Blocker go-live (Critical + High)**
1. C-1 Hapus password default dari UI/dokumen; set password produksi kuat.
2. C-2 / C-3 Siapkan server produksi: user MySQL khusus, phpMyAdmin tidak publik, `display_errors=Off`.
3. H-5 Pasang HTTPS.
4. H-1 Tambah fungsi `esc()` + `safeUrl()` di semua render (`main.js`, `common.js`, `admin.js`).
5. H-2 Wajib POST + cek Content-Type + token CSRF.
6. H-3 Rate limit login, minimum password 12 karakter.
7. H-4 Deploy hanya file yang dibutuhkan; hapus `bukaan.txt` dari repo.

**Tahap 2 — Sebelum / segera setelah go-live (Medium)**
M-1 s.d. M-9: `.htaccess` (security headers, `-Indexes`, proteksi `uploads/` & `api/`), cookie flags, validasi upload & konten, backup + riwayat versi, log admin.

**Tahap 3 — Hardening lanjutan (Low)**
L-1 s.d. L-8 dan item checklist non-security.

---

## Catatan Metodologi & Batasan
- Audit ini berbasis **review kode statis** pada commit `2e17697`. Konfigurasi server produksi (Apache, PHP, MySQL, firewall) belum tersedia sehingga temuan deployment didasarkan pada default XAMPP dan dokumen `SETUP-XAMPP.md`.
- Disarankan setelah perbaikan: uji ulang (re-audit), lalu scan otomatis (mis. OWASP ZAP) terhadap staging sebelum go-live.
