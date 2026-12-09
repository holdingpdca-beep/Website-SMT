# Audit Keamanan & Kesiapan Go-Live (v2): Website SMT / VOLARY (Sisi Kode)

| | |
|---|---|
| **Tanggal audit** | 9 Desember 2026 |
| **Commit** | `697b9a4` "Update Dashboard Elektronik SMT" (branch `main`) |
| **Pembanding** | Audit v1 (`AUDIT-SECURITY.md`, commit `2e17697`) |
| **Cakupan** | **Kode dan file di repo saja**: `api/*.php`, `js/*.js`, `*.html`, `.htaccess`, `uploads/.htaccess`, `robots.txt`, `.gitignore`, dokumen dan file yang ter-commit |
| **Di luar cakupan** | Pekerjaan yang sepenuhnya menjadi tugas DevOps (konfigurasi server, firewall, user MySQL, sertifikat HTTPS, backup infrastruktur). Akan dibahas di audit terpisah. |
| **Metode** | Review kode manual (statis) dan lint sintaks (`php -l`, `node --check`, semuanya lolos). Belum ada uji penetrasi pada server yang berjalan. |

> ⚠️ **File ini berisi peta celah keamanan. Jangan di-deploy ke server dan jangan di-commit ke repo publik.**

### Arsitektur produksi (konteks penilaian severity)

| Komponen | Kondisi |
|---|---|
| Server aplikasi (Apache + PHP) | Server sendiri, IP publik, **tidak memakai XAMPP** |
| Server database (MySQL) | Server **terpisah**, IP publik |
| Isi database produksi | **Dibuat baru** (tidak mengimpor database lokal) |

---

## 1. Ringkasan

Update kali ini **memperbaiki sebagian besar temuan kode** dari audit v1: XSS, CSRF, brute-force, cookie sesi, validasi upload, kebocoran error, dan security header. Sisa pekerjaan di sisi kode berkaitan dengan **cara aplikasi menangani password awal dan koneksi database**, file internal di repo, serta hardening tambahan.

| Severity | Jumlah | Arti |
|---|---|---|
| 🔴 **Critical** | 0 | — |
| 🟠 **High** | 3 | Wajib diselesaikan sebelum go-live. |
| 🟡 **Medium** | 8 | Sebaiknya selesai sebelum go-live. |
| 🔵 **Low** | 13 | Hardening, bisa dijadwalkan setelah go-live. |

**Kesimpulan: dari sisi kode, website BELUM SIAP go-live**, tetapi sisa pekerjaannya kecil. Tiga temuan High:
1. **H-1:** File internal, termasuk audit v1 yang berisi daftar celah, **sudah ter-push ke GitHub**.
2. **H-2:** Karena database dibuat baru, kode **pasti** menulis password admin awal ke `api/INITIAL-ADMIN-PASSWORD.txt` di dalam webroot.
3. **H-3:** Kode koneksi database belum mendukung TLS, padahal koneksi ke server DB melewati internet.

**Hal yang sudah baik:**
- Semua output konten di halaman publik dan admin sudah melalui `esc()`, `safeUrl()`, `cssUrl()`, dan `waDigits()` ([js/data.js:40-55](js/data.js#L40-L55)).
- Endpoint yang mengubah data wajib memakai POST, `Content-Type: application/json`, dan token CSRF ([api/config.php:73-104](api/config.php#L73-L104)).
- Cookie sesi memakai `HttpOnly`, `SameSite=Strict`, dan `Secure` saat diakses lewat HTTPS. Ada juga idle timeout 30 menit.
- Login dibatasi 5 kali gagal per 15 menit per IP, ditambah jeda 1 detik dan balasan 401. Password baru minimal 12 karakter.
- Upload diverifikasi dengan `getimagesizefromstring`, ekstensi diambil dari tipe asli, decode base64 memakai mode strict, dan eksekusi PHP di `uploads/` dimatikan.
- Tidak ditemukan SQL injection karena semua query memakai prepared statement atau query tetap.
- Kredensial DB sudah dibaca dari environment variable (`SMT_DB_*`), sehingga tidak perlu disimpan di kode.
- Database baru tidak lagi memakai `admin123`; password awal dibuat acak.
- Ada riwayat versi konten (50 versi terakhir), termasuk saat reset.

---

## 2. Status Perbaikan Temuan Audit v1

| ID v1 | Temuan | Status | Catatan |
|---|---|---|---|
| C-1 | Password default `admin123` | ✅ Selesai | UI bersih, dan seed DB baru memakai password acak. Dokumen masih perlu dibersihkan (**L-11**). |
| C-2 | MySQL `root` tanpa password | ⚠️ Sebagian | Env var sudah didukung, tetapi fallback `root`/kosong masih ada di kode (**L-5**). Konfigurasi server DB di luar cakupan. |
| C-3 | Deploy pakai XAMPP apa adanya | ✅ N/A | Produksi tidak memakai XAMPP. |
| H-1 | Stored XSS | ✅ Selesai | Sisa pertahanan berlapis di **M-2** dan **M-6**. |
| H-2 | CSRF / reset via GET | ✅ Selesai | |
| H-3 | Brute-force login | ✅ Selesai | Ada catatan kecil di **M-4**. |
| H-4 | File internal ikut deploy/repo | ⚠️ Sebagian | Lihat **H-1**. |
| H-5 | Belum HTTPS | — Di luar cakupan | Tugas DevOps. Dukungan di kode (HSTS, cookie `Secure`) sudah siap. |
| M-1 | Error DB bocor ke klien | ✅ Selesai | |
| M-2 | Flag cookie sesi | ✅ Selesai | Belum ada timeout absolut (**L-7**). |
| M-3 | Validasi upload | ✅ Selesai | |
| M-4 | Security header | ⚠️ Sebagian | CSP masih `'unsafe-inline'` (**M-2**). |
| M-5 | Validasi skema konten | ⚠️ Sebagian | Lihat **M-6**. |
| M-6 | Riwayat versi / backup | ⚠️ Sebagian | Riwayat ada, tetapi belum ada UI restore (**M-5**). |
| M-7 | Audit log admin | ❌ Belum | Lihat **M-4**. |
| M-8 | Directory listing / akses file | ✅ Selesai* | *Bergantung pada `.htaccess` (**H-2**). |
| M-9 | `display_errors` | ✅ Selesai | |
| L-1 | DDL di setiap request | ❌ Belum | Naik menjadi **M-8**. |
| L-2 | `rel="noopener"` | ✅ Selesai | |
| L-3 | Kode localStorage tidak terpakai | ❌ Belum | **L-6** |
| L-4 | `trim()` password tidak konsisten | ✅ Selesai | |
| L-5 | Login gagal → 200 | ✅ Selesai | |
| L-6 | Google Fonts | ❌ Belum | **L-8** |
| L-7 | Logout via GET | ✅ Selesai | |
| L-8 | Batas ukuran body | ✅ Selesai | `LimitRequestBody 12 MB` |

---

## 3. 🟠 HIGH

### H-1. File internal masih ter-track di git dan sudah ter-push ke GitHub
- **Lokasi:** [.gitignore](.gitignore), `git ls-files`
- **Masalah:** `.gitignore` hanya mencegah file **baru** masuk ke repo. File berikut sudah ter-commit dan ter-push ke `origin` (`github.com/smartmulia/website-smt`):
  - `AUDIT-SECURITY.md`: daftar lengkap celah v1 beserta lokasinya
  - `bukaan.txt`: transkrip berisi path lokal dan `admin123`
  - `ChatGPT Image ....png` (1,9 MB), `Cara Buka/Screenshot ....png`
  - `uploads/img_*.jpg` (6 file), `foto/*.jpg`

  File audit ini (`AUDIT-SECURITY-v2.md`) juga **tidak** tercakup `.gitignore`, karena yang terdaftar hanya `AUDIT-SECURITY.md`.
- **Dampak:** Bila repo publik, atau suatu saat dijadikan publik atau di-fork, peta celah dan informasi internal terbuka. Riwayat git tetap menyimpannya walaupun file dihapus belakangan.
- **Perbaikan:**
  1. Pemilik repo memastikan repo GitHub berstatus **Private**.
  2. Keluarkan file dari git (file tetap ada di komputer):
     ```bash
     git rm --cached AUDIT-SECURITY.md bukaan.txt "ChatGPT Image Sep 17, 2026, 11_27_30 AM.png" uploads/img_*.jpg
     git rm --cached -r "Cara Buka"
     ```
  3. Ganti baris `AUDIT-SECURITY.md` di `.gitignore` menjadi `AUDIT-*.md`, lalu commit.
  4. Bila repo pernah publik: anggap isinya sudah bocor dan pertimbangkan membersihkan riwayat dengan `git filter-repo`.

### H-2. Password admin awal ditulis ke webroot
- **Lokasi:** [api/db.php:89-102](api/db.php#L89-L102)
- **Masalah:** Karena database produksi dibuat baru, saat request pertama kode akan membuat password acak dan menulisnya ke `api/INITIAL-ADMIN-PASSWORD.txt`. Lokasi ini ada di dalam webroot dengan nama yang mudah ditebak, dan satu-satunya pelindungnya adalah aturan `.txt` di [.htaccess](.htaccess). Aturan itu tidak berlaku bila server tidak membaca `.htaccess` (`AllowOverride None` adalah default Apache di Debian/Ubuntu/RHEL, dan Nginx tidak membaca `.htaccess` sama sekali). Hal yang sama berlaku untuk semua proteksi file lain di `.htaccess`.
- **Dampak:** Bila `.htaccess` tidak aktif, siapa pun bisa membuka `https://domain/api/INITIAL-ADMIN-PASSWORD.txt` dan langsung login sebagai admin.
- **Perbaikan (kode):**
  1. Jangan tulis password ke dalam webroot. Pilih salah satu:
     - tulis hanya ke `error_log()` (terbaca di log server, tidak bisa diakses lewat web), atau
     - tulis ke luar webroot, mis. `dirname(__DIR__, 2) . '/smt-initial-password.txt'`.
  2. Utamakan `SMT_ADMIN_PASSWORD` dari env (sudah didukung). Dokumentasikan bahwa env ini harus di-set sebelum request pertama.
  3. Gabungkan dengan perbaikan **M-7** (jangan simpan hash bila password gagal dicatat).

### H-3. Kode koneksi database belum mendukung TLS
- **Lokasi:** [api/db.php:14-17](api/db.php#L14-L17), [api/db.php:23](api/db.php#L23), [api/db.php:32](api/db.php#L32)
- **Masalah:** Opsi PDO tidak memakai SSL (`PDO::MYSQL_ATTR_SSL_CA` dan sejenisnya). Server DB berada di server terpisah ber-IP publik, sehingga semua query dan hasilnya, termasuk hash password admin dan seluruh konten, berjalan di internet dalam plaintext. Selama kode belum mendukung TLS, server DB juga tidak bisa mewajibkan koneksi terenkripsi tanpa membuat website mati.
- **Dampak:** Pihak di jalur jaringan bisa membaca data. Mereka juga bisa memodifikasi lalu lintas (man-in-the-middle), misalnya menyuntikkan konten berbahaya atau mengganti nomor WhatsApp pada respons database.
- **Perbaikan (kode):** Tambahkan opsi SSL yang dibaca dari env, agar kode tetap jalan di lokal tanpa TLS:
  ```php
  $opt = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ];
  if ($ca = getenv('SMT_DB_SSL_CA')) {
    $opt[PDO::MYSQL_ATTR_SSL_CA] = $ca;
    $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
  }
  ```
  Kode ini harus di-deploy **sebelum** server DB diatur untuk mewajibkan TLS.

---

## 4. 🟡 MEDIUM

### M-1. `robots.txt` justru terblokir oleh `.htaccess` (403)
- **Lokasi:** [.htaccess:34-36](.htaccess#L34-L36), [robots.txt](robots.txt)
- **Masalah:** Aturan `<FilesMatch "\.(md|txt|log|sql)$"> Require all denied` juga berlaku untuk `robots.txt`, sehingga mesin pencari menerima 403. Google memperlakukan `robots.txt` yang membalas 4xx sebagai "tidak ada batasan", jadi `Disallow: /admin.html` dan `/api/` tidak berlaku.
- **Perbaikan:** Tambahkan pengecualian setelah blok tersebut:
  ```apache
  <Files "robots.txt">
    Require all granted
  </Files>
  ```

### M-2. CSP masih mengizinkan `'unsafe-inline'` untuk script
- **Lokasi:** [.htaccess:27](.htaccess#L27), `<script>smtBoot(...)</script>` di semua halaman publik, `onclick="..."` di [js/admin.js](js/admin.js) dan [js/main.js:168](js/main.js#L168)
- **Masalah:** Selama `'unsafe-inline'` aktif, CSP tidak mampu menahan XSS bila suatu saat ada render baru yang lupa memakai `esc()`. Sekarang CSP hanya berguna untuk `frame-ancestors`, `object-src`, dan `connect-src`.
- **Perbaikan:** Pindahkan pemanggilan `smtBoot(...)` ke file JS per halaman atau pakai atribut `data-page` pada `<body>`. Ganti `onclick` di admin dengan `addEventListener` atau event delegation (`data-action`). Setelah itu, hapus `'unsafe-inline'` dari `script-src`.

### M-3. Ganti password tidak meminta password lama, dan sesi lain tidak diputus
- **Lokasi:** [api/password.php](api/password.php), [js/admin.js:455](js/admin.js#L455)
- **Masalah:** Siapa pun yang memegang sesi admin aktif (komputer ditinggal dalam keadaan login, atau sesi dibajak) bisa langsung mengganti password dan mengunci pemilik asli. Setelah ganti password, sesi lain tetap hidup. Kolom "Password Baru" juga memakai `<input>` teks biasa, sehingga password terlihat di layar.
- **Perbaikan:** Wajibkan `current_password` lalu cek dengan `password_verify`. Simpan `pass_version` di `site_settings` dan di `$_SESSION`, lalu tolak sesi yang versinya berbeda. Pakai `type="password"`.

### M-4. Rate-limit login bisa dilewati, dan tidak ada audit log aktivitas admin
- **Lokasi:** [api/login.php:11-21](api/login.php#L11-L21), [api/login.php:41](api/login.php#L41)
- **Masalah:**
  - *Race condition:* jumlah percobaan dihitung **sebelum** percobaan gagal dicatat, sehingga puluhan request paralel lolos sebelum batas 5 tercapai. Latensi ke DB remote memperlebar jendela ini.
  - *Fail-open:* bila query `login_attempts` error (misalnya koneksi ke DB remote putus sesaat), rate-limit dilewati tanpa pemberitahuan (`catch {}`).
  - Hanya ada batas per IP, tanpa batas global. Serangan terdistribusi (banyak IP) tidak terbatasi.
  - Bila nanti dipasang di belakang reverse proxy atau CDN, `REMOTE_ADDR` adalah IP proxy. Akibatnya semua orang berbagi kuota, dan penyerang bisa mengunci admin asli.
  - Data `login_attempts` dihapus setelah 1 jam, dan perubahan konten tidak mencatat IP atau waktu login. Tidak ada jejak audit bila terjadi insiden.
- **Perbaikan:** Catat percobaan gagal **sebelum** `password_verify`, dan tolak login (fail-closed) bila pengecekan rate-limit error. Tambahkan batas global (mis. 50 gagal per jam untuk semua IP). Bila memakai proxy, ambil IP asli hanya dari header proxy tepercaya. Buat tabel `admin_log` (waktu, IP, aksi `login/save/upload/reset/password`) dan simpan minimal 90 hari.

### M-5. Riwayat versi konten belum bisa dipakai dari panel admin
- **Lokasi:** [api/db.php:53-59](api/db.php#L53-L59), [api/db.php:127-140](api/db.php#L127-L140), [js/admin.js](js/admin.js) (menu Pengaturan)
- **Masalah:** Tabel `site_content_history` sudah terisi, tetapi tidak ada endpoint atau UI untuk melihat dan memulihkan versi lama, sehingga pemulihan harus lewat akses langsung ke database. Tombol **Reset ke Awal** masih tersedia, dan di database baru isinya akan mengembalikan seluruh konten ke data contoh.
- **Perbaikan:** Buat endpoint `api/history.php` (list dan restore, dengan auth, POST, dan CSRF) beserta tampilan daftar versi di menu Pengaturan. Pertimbangkan menyembunyikan tombol Reset di produksi, atau minta konfirmasi dengan mengetik ulang kata tertentu.

### M-6. Validasi konten di server masih minimal, dan URL tidak disanitasi di server
- **Lokasi:** [api/content.php:32-39](api/content.php#L32-L39), [api/db.php:117-120](api/db.php#L117-L120)
- **Masalah:** Server hanya mengecek keberadaan `brand`, `products`, dan `stores`, serta membersihkan nomor WA. Nilai seperti `javascript:...` di `maps`, `image`, atau `logo`, maupun HTML di teks, tetap tersimpan di database. Saat ini aman karena frontend memakai `safeUrl`/`esc`, tetapi pertahanan bergantung pada satu lapis saja.
- **Perbaikan:** Di `save_content`, telusuri field URL (`image`, `images[]`, `logo`, `maps`) dan kosongkan nilai yang tidak cocok dengan pola `safeUrl`. Batasi juga panjang string dan jumlah item array.

### M-7. Password awal bisa hilang tanpa jalan pemulihan
- **Lokasi:** [api/db.php:92-98](api/db.php#L92-L98)
- **Masalah:** `@file_put_contents` gagal tanpa pemberitahuan bila folder `api/` tidak bisa ditulis oleh user web server (umum di server produksi). Hash password tetap disimpan ke DB, sehingga tidak ada yang tahu password admin dan tidak ada prosedur reset yang terdokumentasi.
- **Perbaikan:** Bila password gagal dicatat, tulis peringatan ke `error_log` dan **jangan** simpan hash (supaya request berikutnya mencoba lagi). Dokumentasikan prosedur pemulihan: hapus baris `admin_pass_hash`, lalu muat ulang halaman.

### M-8. `CREATE DATABASE/TABLE` dijalankan di setiap request ke DB remote
- **Lokasi:** [api/db.php:19-71](api/db.php#L19-L71)
- **Masalah:** Setiap request, termasuk halaman publik, membuka **2 koneksi** lewat internet ke server DB (1 tanpa nama DB untuk `CREATE DATABASE`, 1 ke `smt_jewelry`). Request itu juga menjalankan 4 `CREATE TABLE IF NOT EXISTS` dan 2 `SELECT COUNT` seed. Latensi dan beban DB naik, dan user DB aplikasi terpaksa punya hak `CREATE`, sehingga tidak bisa dibatasi ke hak minimal.
- **Perbaikan:** Pindahkan pembuatan database, tabel, dan seed ke skrip `api/setup.php` yang dijalankan **sekali** via CLI (`php api/setup.php`) dan menolak dijalankan lewat web (`if (PHP_SAPI !== 'cli') exit;`). `db()` cukup membuka satu koneksi ke `DB_NAME`.

---

## 5. 🔵 LOW

| ID | Temuan | Lokasi | Perbaikan |
|---|---|---|---|
| L-1 | `ErrorDocument 404 /404.html` memakai path absolut. Bila situs dipasang di subfolder, halaman 404 kustom tidak tampil. | [.htaccess:10](.htaccess#L10) | Sesuaikan path dengan lokasi deploy. |
| L-2 | `Header set` di `uploads/.htaccess` tidak dibungkus `<IfModule mod_headers.c>`, sehingga muncul error 500 untuk semua gambar bila `mod_headers` mati. | [uploads/.htaccess:28](uploads/.htaccess#L28) | Bungkus dengan `<IfModule mod_headers.c>`. |
| L-3 | HSTS memakai `includeSubDomains`. Bila domain utama perusahaan dipakai, subdomain lain yang belum HTTPS akan rusak. | [.htaccess:23](.htaccess#L23) | Hapus `includeSubDomains` kecuali semua subdomain sudah HTTPS. |
| L-4 | Label di placeholder SVG `ph()` tidak di-escape. Tidak bisa menjalankan script (dipakai sebagai background CSS), tetapi nama produk yang mengandung `<` atau `&` membuat placeholder rusak. | [js/data.js:64](js/data.js#L64) | `${esc(label)}` |
| L-5 | Fallback kredensial DB (`127.0.0.1`, `root`, password kosong) masih ada. Di produksi, bila env lupa di-set, website langsung mati (tidak ada MySQL lokal), dan penyebabnya tidak jelas. | [api/config.php:11-15](api/config.php#L11-L15) | Hapus fallback `root`/kosong, dan tulis pesan jelas ke `error_log` bila env tidak ada. Untuk lokal, isi env lewat file `.env` di luar repo atau `SetEnv` lokal. |
| L-6 | Kode lama localStorage (`loadData`, `saveData`, `resetData`, `SMT_AUTH`, komentar "disimpan di localStorage") masih ada dan menyesatkan. | [js/data.js:3](js/data.js#L3), [js/data.js:144-158](js/data.js#L144-L158), [js/common.js:176](js/common.js#L176) | Hapus. |
| L-7 | Hanya ada idle timeout. Sesi yang terus aktif tidak pernah kedaluwarsa (tidak ada timeout absolut). | [api/config.php:107-115](api/config.php#L107-L115) | Simpan `$_SESSION['login_at']` dan paksa login ulang setelah mis. 8 jam. |
| L-8 | Google Fonts mengirim IP pengunjung ke pihak ketiga. | semua `*.html` | Self-host font di `assets/fonts/`, atau cantumkan di kebijakan privasi. |
| L-9 | `safeUrl()` menerima `http://` (bukan hanya `https://`). Gambar HTTP memicu mixed-content dan memungkinkan pelacakan dari domain luar. | [js/data.js:45-48](js/data.js#L45-L48) | Izinkan `https://` saja, atau batasi ke domain tertentu. |
| L-10 | Saat API gagal (misalnya DB remote tidak terjangkau), `smtBoot` diam-diam menampilkan data contoh (harga, alamat, dan nomor WA contoh `628123456789`). | [js/api.js:124-137](js/api.js#L124-L137), [js/data.js:71](js/data.js#L71) | Tampilkan pesan "sedang pemeliharaan" dan jangan pakai data contoh di produksi. |
| L-11 | Dokumentasi masih menyebut `admin123`, user `root`, dan alur XAMPP. Kode merujuk ke `GO-LIVE-CHECKLIST.md` yang tidak ada. | [PANDUAN.md:14](PANDUAN.md#L14), [SETUP-XAMPP.md:52](SETUP-XAMPP.md#L52), [SETUP-XAMPP.md:94](SETUP-XAMPP.md#L94), [api/config.php:8](api/config.php#L8) | Perbarui dokumen: alur `SMT_ADMIN_PASSWORD`, env `SMT_DB_*`/`SMT_DB_SSL_CA`, dan tandai `SETUP-XAMPP.md` sebagai panduan lokal. Perbaiki atau hapus rujukan `GO-LIVE-CHECKLIST.md`. |
| L-12 | Session PHP disimpan di file lokal (default). Bila nanti server aplikasi lebih dari satu (load balancer), admin akan sering ter-logout. | [api/config.php:29-42](api/config.php#L29-L42) | Untuk saat ini cukup. Bila skala bertambah, pindahkan session ke Redis/DB. |
| L-13 | Kode hanya diuji di PHP 7.4 (sudah EOL sejak November 2022). Kompatibilitas dengan PHP yang masih didukung (8.2+) belum diuji. | seluruh `api/*.php` | Uji seluruh alur (login, simpan, upload, reset, ganti password) di PHP 8.2+ sebelum go-live. |

---

## 6. Checklist Kesiapan Go-Live (Aplikasi & Konten)

| # | Item | Status | Catatan |
|---|---|---|---|
| 1 | File internal dikeluarkan dari git, dan `AUDIT-*.md` di-ignore | ❌ | H-1 |
| 2 | Password awal tidak ditulis ke webroot | ❌ | H-2 |
| 3 | Dukungan TLS di koneksi database | ❌ | H-3 |
| 4 | `robots.txt` bisa diakses | ❌ | M-1 |
| 5 | Halaman 404 | ✅ | `404.html` sudah ada. Perhatikan L-1. |
| 6 | Meta SEO | ⚠️ | `description`, Open Graph, dan favicon baru ada di `index.html`. `about`, `stores`, `product`, `collection`, dan `promotion` belum. Belum ada `og:image`, `canonical`, maupun `sitemap.xml`. |
| 7 | `noindex` pada admin | ✅ | `admin.html` |
| 8 | Konten asli (bukan demo) | ⚠️ | DB baru di-seed dari `api/default-content.json`, sehingga **seluruh konten produksi awal adalah data contoh**: nomor WA `628123456789`, gambar placeholder `assets/*.svg`, dan link Maps kosong. Semua harus diisi ulang lewat admin sebelum dibuka ke publik. Gambar yang sudah di-upload di lokal tidak ikut. Pertimbangkan memperbarui `default-content.json` dengan konten asli. |
| 9 | Fitur demo atau tidak berfungsi | ⚠️ | **ADD TO CART** hanya `alert('demo')` ([js/main.js:168](js/main.js#L168)). Ikon search dan tas belum berfungsi ([js/common.js:87-88](js/common.js#L87-L88)). "See All" masih `href="#"` ([js/main.js:289](js/main.js#L289), [js/main.js:297](js/main.js#L297)). "Filters ☰" tidak berfungsi ([js/main.js:102](js/main.js#L102)). |
| 10 | Halaman yang di-hold | ⚠️ | `collection.html`, `promotion.html`, dan `product.html` masih bisa dibuka lewat URL langsung. `product.html` merender produk lengkap. |
| 11 | Dokumentasi diperbarui | ❌ | L-11 |
| 12 | Kebijakan privasi (UU PDP) | ❌ | Dibutuhkan bila memakai analytics, WhatsApp, atau font pihak ketiga. |
| 13 | Analytics | ❌ | |
| 14 | Kompresi | ⚠️ | `mod_expires` sudah ada di `.htaccess`. Aturan gzip/brotli (`mod_deflate`) belum. |
| 15 | Aksesibilitas dasar | ⚠️ | Dot slideshow sudah punya `aria-label`. Gambar `background-image` masih tanpa teks alternatif, dan ikon search/tas tanpa label. |
| 16 | Uji di PHP 8.2+ dan lintas browser/mobile | ❓ | L-13. Belum diverifikasi dalam audit ini. |

---

## 7. Urutan Perbaikan yang Disarankan

**Tahap 1: blocker go-live (High)**
1. **H-1**: `git rm --cached` file internal, ganti `.gitignore` menjadi `AUDIT-*.md`, dan pastikan repo Private.
2. **H-2 + M-7**: Ubah penanganan password awal di `api/db.php` (tidak ke webroot, tidak menyimpan hash bila gagal dicatat).
3. **H-3**: Tambahkan opsi TLS di PDO (dibaca dari `SMT_DB_SSL_CA`), lalu deploy sebelum server DB mewajibkan TLS.

**Tahap 2: sebelum atau segera setelah go-live (Medium)**
M-1 (`robots.txt`, perbaikan satu blok), M-8 (pindahkan DDL ke `api/setup.php`), M-3, M-4, M-5, M-6, lalu M-2 (refactor inline script untuk CSP ketat).

**Tahap 3: hardening dan kerapian (Low dan checklist konten)**
Termasuk L-5 (hapus fallback `root`), L-11 (dokumentasi), L-13 (uji PHP 8.2+). Isi ulang seluruh konten produksi (checklist #8) sebelum website diumumkan.

---

## 8. Verifikasi Perilaku Kode Setelah Deploy

Jalankan dari komputer mana pun (ganti `DOMAIN`). Uji ini hanya memeriksa perilaku kode dan file di repo:

```bash
# 1) File sensitif: semua harus 403 atau 404
for p in api/INITIAL-ADMIN-PASSWORD.txt api/default-content.json api/config.php api/db.php \
         PANDUAN.md SETUP-XAMPP.md AUDIT-SECURITY.md bukaan.txt uploads/; do
  printf '%-40s %s\n' "$p" "$(curl -s -o /dev/null -w '%{http_code}' https://DOMAIN/$p)"
done

# 2) robots.txt harus 200
curl -s -o /dev/null -w 'robots.txt %{http_code}\n' https://DOMAIN/robots.txt

# 3) Header keamanan dari .htaccess harus muncul
curl -sI https://DOMAIN/ | grep -iE 'x-frame-options|content-security-policy|x-content-type'

# 4) reset via GET harus 405
curl -s -o /dev/null -w 'reset GET %{http_code}\n' https://DOMAIN/api/reset.php

# 5) login dengan admin123 harus GAGAL (401)
curl -s -o /dev/null -w 'login admin123 %{http_code}\n' -H 'Content-Type: application/json' \
     -d '{"password":"admin123"}' https://DOMAIN/api/login.php

# 6) POST tanpa token CSRF harus ditolak (401 bila belum login, 403 bila sudah login tanpa token)
curl -s -o /dev/null -w 'content POST %{http_code}\n' -H 'Content-Type: application/json' \
     -d '{}' https://DOMAIN/api/content.php
```

---

## 9. Metodologi & Batasan
- Audit statis pada commit `697b9a4`. Diff terhadap audit v1: 21 file, +555/−144 baris.
- Semua file PHP lolos `php -l` (PHP 7.4) dan semua file JS lolos `node --check`. Belum ada uji fungsional atau penetrasi karena server produksi belum tersedia.
- Cakupan dibatasi pada kode dan file di repo. Pekerjaan yang sepenuhnya menjadi tugas DevOps (konfigurasi server, firewall, user MySQL, sertifikat HTTPS, backup infrastruktur) tidak dimasukkan dan perlu diaudit terpisah.
- Severity mempertimbangkan arsitektur produksi yang dikonfirmasi: 2 server terpisah ber-IP publik, tanpa XAMPP, dan database produksi baru.
