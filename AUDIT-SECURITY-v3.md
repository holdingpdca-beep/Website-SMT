# Audit Keamanan & Kesiapan Go-Live (v3): Website SMT / VOLARY (Sisi Kode)

| | |
|---|---|
| **Tanggal audit** | 10 Desember 2026 |
| **Commit** | `450b4d3` "Update Website SMT" (branch `main`) |
| **Pembanding** | Audit v2 (`AUDIT-SECURITY-v2.md`, commit `697b9a4`) |
| **Cakupan** | **Hanya temuan yang membutuhkan perubahan kode / file di repo**: `api/*.php`, `js/*.js`, `*.html`, `.htaccess`, `uploads/.htaccess`, `robots.txt`, `.gitignore`, dokumen di repo |
| **Di luar cakupan** | Pekerjaan yang sepenuhnya tugas DevOps (firewall, user MySQL, sertifikat HTTPS, konfigurasi server, backup infrastruktur). |
| **Metode** | Review kode manual (statis), lint sintaks (`php -l` dan `node --check`, semuanya lolos), dan uji kecil perilaku PHP untuk temuan M-3. Belum ada uji penetrasi pada server yang berjalan. |

> ⚠️ **File ini berisi peta celah keamanan. Jangan di-deploy ke server dan jangan di-commit.** Nama file ini sudah tercakup pola `AUDIT-*.md` di `.gitignore`.

### Arsitektur produksi (konteks penilaian severity)

| Komponen | Kondisi |
|---|---|
| Server aplikasi (Apache + PHP) | Server sendiri, IP publik, tidak memakai XAMPP |
| Server database (MySQL) | Server terpisah, IP publik |
| Isi database produksi | Dibuat baru lewat `php api/setup.php` |

---

## 1. Ringkasan

Update ini **menyelesaikan hampir semua temuan audit v2**. Password awal sudah tidak ditulis ke webroot, TLS ke database didukung, pembuatan tabel dipindah ke `setup.php`, CSP halaman publik sudah tanpa `'unsafe-inline'`, ganti password wajib memakai password lama, ada riwayat versi beserta tombol pulihkan, ada audit log, dan ada sanitasi URL di server.

Sisa temuan sebagian besar adalah **efek samping dari perbaikan baru** dan beberapa kasus tepi yang bisa membuat konten hilang.

| Severity | Jumlah | Arti |
|---|---|---|
| 🔴 **Critical** | 0 | — |
| 🟠 **High** | 1 | Wajib diselesaikan sebelum go-live. |
| 🟡 **Medium** | 5 | Sebaiknya selesai sebelum go-live. |
| 🔵 **Low** | 12 | Hardening, bisa dijadwalkan setelah go-live. |

**Kesimpulan: dari sisi kode, website hampir siap go-live.** Yang wajib diselesaikan adalah **H-1** (file password admin awal bisa jatuh di dalam webroot dan tercatat di log). Dari 5 Medium, yang paling penting diperbaiki sebelum go-live:
- **M-1:** batas login global bisa dipakai siapa pun untuk mengunci admin.
- **M-3:** pemotongan teks bisa mengosongkan seluruh konten website (sudah dibuktikan dengan uji).
- **M-4:** panel admin bisa menimpa konten produksi dengan data contoh.

**Catatan penilaian severity untuk temuan terkait password.** Severity dinilai dari dampak dan kemungkinan terjadinya, bukan dari topiknya:

| Temuan | Severity | Alasan |
|---|---|---|
| H-1: password awal di webroot/log | High | Bisa dibaca **tanpa login** dan langsung memberi akses admin penuh. |
| M-1: batas login global | Medium | Tidak membocorkan password. Dampaknya admin **tidak bisa login** sementara (gangguan ketersediaan). |
| M-2: TLS DB tidak dipaksa | Medium | Yang lewat jaringan adalah **hash** password (bcrypt), bukan password asli. Ini juga hanya terjadi bila env lupa di-set. |
| L-1: sesi lain tidak diputus, password lama bisa ditebak | Low | Penyerang harus **sudah memegang sesi admin** lebih dulu. Cookie sesi sudah `HttpOnly` + `SameSite=Strict` dan XSS sudah ditutup, sehingga prasyarat ini sulit dicapai. |
| L-4: panjang `SMT_ADMIN_PASSWORD` tidak dicek | Low | Nilainya dipilih sendiri oleh tim saat setup, dan password awal wajib diganti setelah login pertama. |

**Hal yang sudah baik (baru di update ini):**
- `api/setup.php` hanya bisa dijalankan lewat CLI, menulis password awal ke luar folder `api/`, dan tidak menyimpan hash bila password gagal dicatat.
- `db()` hanya membuka **1 koneksi** tanpa DDL. TLS aktif dengan verifikasi sertifikat bila `SMT_DB_SSL_CA` di-set ([api/db.php:19-25](api/db.php#L19-L25)).
- Fallback `root` hanya berlaku untuk host lokal ([api/config.php:19-30](api/config.php#L19-L30)).
- Halaman publik di-boot lewat `data-boot` tanpa script inline, sehingga CSP publik memakai `script-src 'self'`.
- Login: percobaan dicatat sebelum verifikasi, ada batas global, fail-closed, dan timeout sesi absolut 8 jam.
- Ganti password wajib memakai password lama, dan input memakai `type="password"`.
- Riwayat versi bisa dilihat dan dipulihkan dari menu Pengaturan. Reset wajib mengetik `RESET`.
- Audit log `admin_log` (login, save, upload, reset, password, restore) disimpan 90 hari.
- Sanitasi URL `logo`/`image`/`maps`/`hero.images` di server, serta batas panjang teks dan jumlah item.
- Halaman publik menampilkan "Sedang Pemeliharaan" bila API gagal, bukan data contoh.
- File internal (audit v1, `bukaan.txt`, screenshot, `foto/`, `uploads/*.jpg`) sudah dikeluarkan dari git.

---

## 2. Status Perbaikan Temuan Audit v2

| ID v2 | Temuan | Status | Catatan |
|---|---|---|---|
| H-2 | Password awal ditulis ke webroot | ⚠️ Sebagian | Tidak lagi ditulis ke `api/`, tetapi masih bisa jatuh di webroot saat deploy di subfolder, dan tercatat di log (**H-1**). |
| H-3 | Belum ada dukungan TLS ke DB | ✅ Selesai | TLS belum dipaksa untuk host remote (**M-2**). |
| M-1 | `robots.txt` terblokir | ✅ Selesai | |
| M-2 | CSP `'unsafe-inline'` | ✅ Selesai (publik) | `admin.html` sengaja masih `'unsafe-inline'` (**L-9**). |
| M-3 | Ganti password tanpa password lama | ✅ Selesai | Sesi lain belum diputus (**L-1**). |
| M-4 | Rate-limit & audit log | ✅ Selesai | Batas global menimbulkan risiko baru (**M-1**). Sisa race kecil di **L-2**. |
| M-5 | UI riwayat versi | ✅ Selesai | |
| M-6 | Sanitasi konten di server | ✅ Selesai | Memunculkan bug pemotongan UTF-8 (**M-3**). |
| M-7 | Password awal hilang | ✅ Selesai | |
| M-8 | DDL di setiap request | ✅ Selesai | |
| L-1 | `ErrorDocument` path absolut | ❌ Belum | **L-7** |
| L-2 | `Header` tanpa `IfModule` di uploads | ✅ Selesai | |
| L-3 | HSTS `includeSubDomains` | ✅ Selesai | |
| L-4 | Label `ph()` tidak di-escape | ✅ Selesai | |
| L-5 | Fallback `root` | ✅ Selesai | |
| L-6 | Kode localStorage | ✅ Selesai | Tersisa `SMT_AUTH` kosmetik (**L-10**). |
| L-7 | Timeout absolut sesi | ✅ Selesai | |
| L-8 | Google Fonts | ❌ Belum | **L-8** |
| L-9 | `safeUrl` menerima `http://` | ⚠️ Sebagian | Klien sudah HTTPS saja, server masih menerima `http://` (**L-3**). |
| L-10 | Data contoh saat API gagal | ⚠️ Sebagian | Publik sudah. Panel admin belum, dan ini lebih berbahaya (**M-4**). |
| L-11 | Dokumentasi | ⚠️ Sebagian | `admin123` sudah hilang. Rujukan `GO-LIVE-CHECKLIST.md` masih ada (**L-6**). |
| L-12 | Session file lokal | — Ditunda | Bukan blocker selama server aplikasi hanya satu. |
| L-13 | Uji PHP 8.2+ | ❓ Belum diverifikasi | **L-11** |

---

## 3. 🟠 HIGH

### H-1. File password admin awal bisa jatuh di dalam webroot, dan password tercatat plaintext di log
- **Lokasi:** [api/setup.php:92-95](api/setup.php#L92-L95)
- **Masalah:**
  - `dirname(__DIR__, 2)` adalah folder **dua tingkat di atas `api/`**. Itu berada di luar webroot **hanya bila** project dipasang tepat di root dokumen (mis. `/var/www/html/api` → `/var/www`). Bila project dipasang di subfolder (mis. `/var/www/html/smt/api` → `/var/www/html`), file `smt-initial-password.txt` masuk ke **root webroot**. `.htaccess` project tidak menjangkau folder itu, sehingga file bisa dibuka di `https://domain/smt-initial-password.txt`.
  - Password plaintext juga ditulis ke `error_log`. Bila `php.ini` mengarahkan log ke file (umum di produksi), password tersimpan permanen di log yang mungkin dibaca banyak orang atau dikirim ke sistem log terpusat.
- **Dampak:** Siapa pun yang membuka file tersebut bisa langsung login sebagai admin dan mengambil alih seluruh konten. Risiko ini berlaku sampai password awal diganti, dan tidak ada yang memaksa penggantian itu. Bila project dipasang tepat di root dokumen, risiko file hilang, tetapi kebocoran lewat log tetap ada.
- **Alasan severity High:** dampaknya pengambilalihan akun admin, setara temuan H-2 di audit v2 (password awal di webroot). Kemungkinannya bergantung pada lokasi deploy yang belum pasti, dan perbaikannya sangat kecil, jadi dinilai konservatif.
- **Perbaikan:** Password sudah ditampilkan di terminal CLI, jadi cukup itu. Hapus penulisan file dan `error_log`. Bila tetap butuh file, tulis ke path eksplisit dari env (`SMT_INITIAL_PASS_FILE`) atau `sys_get_temp_dir()` dengan `chmod 0600`. Di `error_log`, tulis hanya "password awal dibuat", tanpa password-nya.

---

## 4. 🟡 MEDIUM

### M-1. Batas login global bisa dipakai siapa pun untuk mengunci admin (DoS)
- **Lokasi:** [api/login.php:22-26](api/login.php#L22-L26)
- **Masalah:** Setelah 50 percobaan gagal dalam 1 jam **dari IP mana pun**, login ditolak untuk **semua orang**, termasuk admin asli. Penyerang cukup mengirim sekitar 50 request per jam (bisa dari 10 IP × 5 percobaan agar lolos batas per-IP) untuk mengunci panel admin terus-menerus.
- **Dampak:** Admin tidak bisa login untuk memperbarui konten, misalnya saat harus mengganti promo atau nomor WhatsApp yang salah.
- **Perbaikan (pilih salah satu atau gabungkan):**
  - Batas global hanya **memperlambat** (mis. `sleep(3)`), bukan memblokir.
  - Kecualikan IP yang pernah login sukses dalam 30 hari terakhir (data dari tabel `admin_log`).
  - Tambahkan CAPTCHA (mis. Cloudflare Turnstile) saat batas global tercapai, alih-alih menolak.
  - Sediakan jalan darurat lewat CLI, misalnya `php api/setup.php --clear-login-attempts`.

### M-2. TLS ke database tidak dipaksa untuk host remote
- **Lokasi:** [api/config.php:34-35](api/config.php#L34-L35), [api/db.php:19-25](api/db.php#L19-L25), [api/setup.php:23-28](api/setup.php#L23-L28)
- **Masalah:** Bila `SMT_DB_SSL_CA` lupa di-set, kode **diam-diam** konek tanpa TLS, termasuk ke host DB remote ber-IP publik. Tidak ada peringatan di log. Perlindungan sepenuhnya bergantung pada server DB menolak koneksi non-TLS.
- **Dampak:** Konten, hash password, dan audit log bisa berjalan plaintext di internet tanpa ada yang menyadarinya.
- **Perbaikan:** Samakan logikanya dengan fallback `root`. Untuk host non-lokal tanpa `SMT_DB_SSL_CA`, tolak koneksi (atau minimal tulis `error_log` yang jelas):
  ```php
  if (!DB_SSL_CA && !in_array(DB_HOST, ['127.0.0.1','localhost','::1'], true)
      && getenv('SMT_DB_ALLOW_INSECURE') !== '1') {
    error_log('SMT: SMT_DB_SSL_CA wajib untuk host DB non-lokal (' . DB_HOST . ').');
    json_out(['ok' => false, 'error' => 'Konfigurasi database tidak aman.'], 500);
  }
  ```
  Terapkan juga di `setup.php`.

### M-3. Pemotongan teks bisa merusak UTF-8 dan **mengosongkan seluruh konten website**
- **Lokasi:** [api/db.php:56](api/db.php#L56), [api/db.php:93-96](api/db.php#L93-L96)
- **Masalah:** `substr($v, 0, 20000)` memotong per **byte**. Bila potongan jatuh di tengah karakter multibyte (é, —, “ ”, emoji, dll.), string menjadi UTF-8 tidak valid. `json_encode()` lalu mengembalikan `false`, dan hasil ini **tidak dicek**. `UPDATE site_content SET data = false` menyimpan string kosong, sehingga seluruh konten website terhapus dan riwayat juga mencatat versi kosong.

  Sudah dibuktikan:
  ```
  php -r '$v=substr(str_repeat("a",19999)."é",0,20000); var_dump(json_encode(["x"=>$v], JSON_UNESCAPED_UNICODE));'
  → bool(false)
  ```
- **Dampak:** Satu teks panjang (mis. cerita About yang ditempel dari Word, lebih dari 20.000 byte) bisa membuat website menampilkan data kosong. Konten masih bisa dipulihkan lewat Riwayat Versi, selama admin menyadarinya.
- **Perbaikan:**
  ```php
  if (strlen($v) > 20000) $v = mb_strcut($v, 0, 20000, 'UTF-8');
  ...
  $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  if ($json === false) throw new Exception('json_encode gagal: ' . json_last_error_msg());
  ```
  Exception akan ditangkap `content.php` dan dibalas 503 tanpa menimpa data.

### M-4. Panel admin bisa menimpa konten produksi dengan data contoh
- **Lokasi:** [js/admin.js:46-54](js/admin.js#L46-L54), inisialisasi di [js/admin.js:633-642](js/admin.js#L633-L642)
- **Masalah:** Bila `GET api/content.php` gagal saat halaman admin dibuka (DB remote putus sesaat, timeout), `loadFromServer()` hanya menulis `console.warn`, dan variabel `D` tetap berisi **`SMT_DEFAULT` (data contoh)**. Karena sesi masih aktif, panel admin tetap tampil normal. Begitu admin mengubah satu kolom dan menyimpan, `saveData(D)` mengirim **seluruh data contoh** ke server, sehingga konten asli tertimpa.
- **Dampak:** Konten produksi berubah menjadi data contoh (nomor WA `628123456789`, harga dan alamat contoh). Bisa dipulihkan lewat Riwayat Versi, tetapi website sempat tampil salah ke publik.
- **Perbaikan:** Bila `loadFromServer()` gagal, jangan tampilkan panel edit. Tampilkan pesan "Gagal memuat data dari server, muat ulang halaman", dan blokir `saveData()` dengan flag `loaded = false`.

### M-5. Versi cache-busting tidak dinaikkan padahal JS/HTML berubah tidak kompatibel
- **Lokasi:** semua `*.html` (`?v=20261204a`), [.htaccess:63-70](.htaccess#L63-L70) (`Expires` JS/CSS 7 hari)
- **Masalah:** Update ini menghapus `<script>smtBoot(...)</script>` dari HTML dan memindahkan boot ke `js/api.js` (dispatcher `data-boot`). `SMT_API.setPassword` juga kini butuh password lama. Namun parameter versi tetap `?v=20261204a`. Browser yang sudah meng-cache `api.js` atau `admin.js` lama (hingga 7 hari) akan:
  - menampilkan **halaman publik kosong**, karena HTML baru tidak memanggil boot dan `api.js` lama tidak punya dispatcher;
  - gagal ganti password ("Password lama salah"), karena `admin.js` lama tidak mengirim `current_password`.
- **Dampak:** Tim penguji di staging dan pengunjung lama saat deploy berikutnya bisa melihat website kosong atau rusak. Domain produksi yang baru belum terdampak, tetapi masalah ini akan muncul di setiap rilis berikutnya.
- **Perbaikan:** Naikkan `?v=` di semua HTML setiap kali JS/CSS berubah (mis. `?v=20261210a`). Lebih baik lagi, jadikan langkah wajib di checklist rilis atau isi otomatis dari hash commit.

---

## 5. 🔵 LOW

| ID | Temuan | Lokasi | Perbaikan |
|---|---|---|---|
| L-1 | Setelah ganti password, sesi lain (perangkat lain) tetap aktif dan sesi saat ini tidak di-regenerate. Pengecekan password lama juga tidak dibatasi percobaannya, sehingga sesi yang dibajak bisa dipakai menebak password lama tanpa batas. | [api/password.php](api/password.php) | Simpan `pass_version` di `site_settings` dan `$_SESSION`, lalu tolak sesi dengan versi lama. `session_regenerate_id(true)` setelah sukses. Batasi maks 5 kali salah password lama per sesi. |
| L-2 | Sisa race kecil di rate-limit: pengecekan jumlah dan pencatatan percobaan masih terpisah, sehingga request paralel bisa lolos sedikit di atas batas 5. `INSERT` percobaan gagal yang error juga diabaikan (`catch {}`), yang berarti fail-open. | [api/login.php:12-36](api/login.php#L12-L36) | Catat dulu, baru hitung (`INSERT` lalu `COUNT`), dan tolak bila `INSERT` gagal. |
| L-3 | `smt_safe_url()` di server masih menerima `http://`, tidak konsisten dengan `safeUrl()` klien yang hanya HTTPS. Data `http://` tersimpan tetapi tidak tampil, sehingga admin bingung. | [api/db.php:42-46](api/db.php#L42-L46) | Samakan dengan klien: hapus `http://` dari regex. |
| L-4 | `SMT_ADMIN_PASSWORD` dari env tidak dicek panjangnya. Password awal di bawah 12 karakter tetap diterima. | [api/setup.php:84-88](api/setup.php#L84-L88) | Tolak (atau peringatkan di CLI) bila `strlen < 12`. |
| L-5 | `setup.php` dijalankan via CLI, sehingga **tidak** membaca `SetEnv` Apache. Bila env `SMT_DB_*` tidak di-export di shell, setup memakai `127.0.0.1` + `root` dan gagal dengan pesan yang membingungkan. | [api/setup.php:15](api/setup.php#L15), [api/config.php:11-30](api/config.php#L11-L30) | Di awal `setup.php`, cetak host dan user DB yang dipakai, dan hentikan dengan pesan jelas bila `SMT_DB_HOST` tidak di-set. Dokumentasikan perintahnya: `SMT_DB_HOST=... SMT_DB_USER=... php api/setup.php`. |
| L-6 | Kode dan dokumen merujuk ke `GO-LIVE-CHECKLIST.md`, yang tidak ada di repo (di-ignore). Pembaca baru tidak tahu harus mencari di mana. | [api/config.php:8](api/config.php#L8), [PANDUAN.md:23](PANDUAN.md#L23), [SETUP-XAMPP.md:54](SETUP-XAMPP.md#L54) | Sebutkan lokasi dokumen tersebut (mis. drive internal), atau ganti rujukannya ke "panduan deploy produksi dari tim DevOps". |
| L-7 | `ErrorDocument 404 /404.html` memakai path absolut. Halaman 404 kustom tidak tampil bila situs dipasang di subfolder. | [.htaccess:10](.htaccess#L10) | Sesuaikan path dengan lokasi deploy. |
| L-8 | Google Fonts mengirim IP pengunjung ke pihak ketiga. | semua `*.html` | Self-host font di `assets/fonts/`, atau cantumkan di kebijakan privasi. |
| L-9 | `admin.html` masih memakai CSP `'unsafe-inline'` untuk script (36 `onclick` inline di `admin.js`). Konten sudah di-escape, jadi ini hanya pertahanan berlapis. | [.htaccess:30-39](.htaccess#L30-L39), [js/admin.js](js/admin.js) | Bertahap: ganti `onclick` dengan event delegation (`data-action`), lalu samakan CSP admin dengan halaman publik. |
| L-10 | Flag kosmetik `SMT_AUTH` di `sessionStorage` masih dipakai. Tidak berbahaya karena otorisasi ada di server, tetapi menyesatkan pembaca kode. | [js/data.js:9](js/data.js#L9), [js/admin.js:57](js/admin.js#L57) | Hapus `isLogged()` dan `SMT_AUTH` bila tidak dipakai untuk logika UI. |
| L-11 | Kode baru diuji di PHP 7.4 (EOL). Konstanta `PDO::MYSQL_ATTR_SSL_*` sudah berstatus deprecated di PHP 8.5 (diganti `Pdo\Mysql::ATTR_SSL_*`). | [api/db.php:20-24](api/db.php#L20-L24), [api/setup.php:23-28](api/setup.php#L23-L28) | Uji seluruh alur di versi PHP produksi (8.2+). Siapkan percabangan `class_exists('Pdo\Mysql')` bila produksi memakai PHP 8.5+. |
| L-12 | Upload tidak dibatasi jumlah atau total ukurannya, dan gambar yang sudah tidak dipakai konten tidak pernah dihapus. Folder `uploads/` terus membesar. | [api/upload.php](api/upload.php) | Batasi upload per jam per sesi. Sediakan skrip CLI untuk menghapus file `uploads/` yang tidak dirujuk konten maupun riwayat. |

---

## 6. Checklist Kesiapan Go-Live (Aplikasi & Konten)

| # | Item | Status | Catatan |
|---|---|---|---|
| 1 | Password awal tidak ke webroot dan tidak ke log | ❌ | H-1 |
| 2 | Dukungan TLS ke database | ✅ | Dipaksa untuk host remote: belum (M-2). |
| 3 | Konten tidak bisa terhapus karena bug | ❌ | M-3, M-4 |
| 4 | Versi cache-busting dinaikkan | ❌ | M-5 |
| 5 | `robots.txt` dapat diakses | ✅ | |
| 6 | Halaman 404 | ✅ | Perhatikan L-7. |
| 7 | Meta SEO | ⚠️ | `description` + favicon sudah ada di `index`, `about`, dan `stores`. **Belum** ada di `product.html`, `collection.html`, dan `promotion.html`. Belum ada `og:image`, `canonical`, maupun `sitemap.xml`. |
| 8 | `noindex` pada admin | ✅ | |
| 9 | Konten asli (bukan demo) | ⚠️ | `setup.php` mengisi DB dari `api/default-content.json`, sehingga **konten awal produksi adalah data contoh** (WA `628123456789`, gambar placeholder, Maps kosong). Isi ulang lewat admin sebelum diumumkan, atau perbarui `default-content.json` dengan konten asli. |
| 10 | Fitur demo atau tidak berfungsi | ⚠️ | **ADD TO CART** masih `alert("... (demo)")` ([js/main.js:193-194](js/main.js#L193-L194)). Ikon search dan tas belum berfungsi ([js/common.js:87-88](js/common.js#L87-L88)). "See All" `href="#"` ([js/main.js:291](js/main.js#L291), [js/main.js:299](js/main.js#L299)) dan "Filters ☰" ([js/main.js:102](js/main.js#L102)) ada di halaman yang di-hold. |
| 11 | Halaman yang di-hold | ⚠️ | `collection.html` dan `promotion.html` sudah "coming soon". `product.html` masih merender produk lengkap lewat URL langsung. Pastikan ini disengaja. |
| 12 | Dokumentasi | ⚠️ | L-5, L-6 |
| 13 | Kebijakan privasi (UU PDP) | ❌ | Dibutuhkan bila memakai analytics, WhatsApp, atau font pihak ketiga. |
| 14 | Kompresi (`mod_deflate`) di `.htaccess` | ❌ | `mod_expires` sudah ada, gzip/brotli belum. |
| 15 | Aksesibilitas dasar | ⚠️ | Gambar `background-image` tanpa teks alternatif, dan ikon search/tas tanpa label. |
| 16 | Uji fungsional di PHP produksi + lintas browser/mobile | ❓ | L-11. Termasuk alur `setup.php` → login → simpan → upload → riwayat → restore → ganti password. |

---

## 7. Urutan Perbaikan yang Disarankan

**Tahap 1: blocker go-live**
1. **H-1**: Hapus penulisan file `smt-initial-password.txt` dan password di `error_log`. Cukup tampilkan di terminal CLI.
2. **M-3**: `mb_strcut` + cek hasil `json_encode` (perubahan 2 baris, mencegah konten hilang).
3. **M-4**: Blokir panel admin bila data gagal dimuat.
4. **M-1**: Ubah batas login global agar tidak bisa dipakai mengunci admin.
5. **M-5**: Naikkan `?v=` di semua HTML.

**Tahap 2: sebelum atau segera setelah go-live**
M-2 (paksa TLS untuk host remote), L-1, L-2, L-4, L-5.

**Tahap 3: hardening dan kerapian**
Sisa Low dan checklist konten (#7, #9, #10, #13 sampai #16).

---

## 8. Verifikasi Perilaku Kode

**Lokal / staging (sebelum deploy):**

```bash
# M-3: harus TIDAK lagi menghasilkan bool(false) setelah diperbaiki
php -r 'require "api/db.php"; $d=smt_sanitize_content(["x"=>str_repeat("a",19999)."é"]);
        var_dump(json_encode($d, JSON_UNESCAPED_UNICODE) !== false);'

# M-5: semua HTML harus memakai versi baru yang sama
grep -ho 'v=[0-9a-z]*' *.html | sort | uniq -c
```

**Setelah deploy (ganti `DOMAIN`):**

```bash
# File sensitif: semua harus 403 atau 404
for p in api/setup.php api/default-content.json api/config.php api/db.php \
         PANDUAN.md SETUP-XAMPP.md AUDIT-SECURITY-v2.md smt-initial-password.txt uploads/; do
  printf '%-32s %s\n' "$p" "$(curl -s -o /dev/null -w '%{http_code}' https://DOMAIN/$p)"
done

# robots.txt harus 200
curl -s -o /dev/null -w 'robots.txt %{http_code}\n' https://DOMAIN/robots.txt

# CSP publik TANPA unsafe-inline; CSP admin boleh unsafe-inline
curl -sI https://DOMAIN/ | grep -i content-security-policy
curl -sI https://DOMAIN/admin.html | grep -i content-security-policy

# reset via GET harus 405; history tanpa login harus 401
curl -s -o /dev/null -w 'reset GET %{http_code}\n'   https://DOMAIN/api/reset.php
curl -s -o /dev/null -w 'history GET %{http_code}\n' https://DOMAIN/api/history.php

# login dengan admin123 harus GAGAL (401)
curl -s -o /dev/null -w 'login admin123 %{http_code}\n' -H 'Content-Type: application/json' \
     -d '{"password":"admin123"}' https://DOMAIN/api/login.php
```

---

## 9. Metodologi & Batasan
- Audit statis pada commit `450b4d3`. Diff terhadap audit v2: 40 file, +766/−529 baris (termasuk penghapusan file internal).
- Semua file PHP lolos `php -l` (PHP 7.4) dan semua file JS lolos `node --check`. Temuan M-3 dibuktikan dengan uji perilaku `json_encode` di PHP 7.4.
- Cakupan dibatasi pada perubahan yang harus dilakukan di kode atau file repo. Konfigurasi server, firewall, user MySQL, sertifikat, dan backup infrastruktur tidak dinilai.
- Belum ada uji fungsional end-to-end maupun uji penetrasi, karena server produksi dan staging belum tersedia.
