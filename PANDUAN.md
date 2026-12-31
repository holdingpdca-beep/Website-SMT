# SMT Jewelry — Website & Panel Admin

Website perhiasan **SMT Jewelry** (Serba Mulia Group) sesuai desain mockup.
Terdiri dari **situs publik** (siapa saja bisa lihat) dan **panel admin** (untuk update konten).

## Cara Membuka (PENTING — kini pakai backend PHP + MySQL)
Website ini sekarang memakai **server (XAMPP)**, jadi **tidak bisa** lagi dibuka
dengan klik dua kali `index.html`. Ikuti langkah di **`SETUP-XAMPP.md`**:
1. Jalankan **Apache** + **MySQL** di XAMPP Control Panel.
2. Copy folder ini ke `C:\xampp\htdocs\smt`.
3. Buka `http://localhost/smt/` (publik) atau `http://localhost/smt/admin.html` (admin).

## Login Admin
- **Tidak ada password default.** Password admin awal diisi dari **hash**
  (`SMT_ADMIN_PASSWORD_HASH` di `.env`, lihat `.env.example`) saat `php api/setup.php`
  dijalankan. Password asli tidak pernah ditulis di file.
- Ganti password lewat menu **Pengaturan** di dalam panel admin (minimal 12 karakter;
  perlu memasukkan password lama).
- Lupa password? Buat hash baru (perintah ada di `.env.example`), lalu
  `UPDATE site_settings SET v='<hash>' WHERE k='admin_pass_hash';`

> Catatan: `SETUP-XAMPP.md` adalah panduan **lingkungan lokal (XAMPP)** untuk
> pengembangan. Untuk produksi, ikuti `GO-LIVE-CHECKLIST.md` (server sendiri,
> user MySQL khusus `SMT_DB_*`, HTTPS).

## Yang Bisa Diubah Admin
| Menu | Fungsi |
|------|--------|
| Homepage | Judul hero, deskripsi, banner |
| Produk | Tambah/edit/hapus produk, harga, gambar, spesifikasi |
| Kategori | Kategori koleksi (Rings, Necklace, dll) |
| Promosi | Banner diskon + daftar promo |
| Journal | Artikel inspirasi |
| Toko | Daftar lokasi toko + Google Maps |
| About Us | Cerita brand + timeline perjalanan |
| Pengaturan | Nama brand, nomor WhatsApp, password, backup data |

## Halaman Website
- `index.html` — Homepage
- `collection.html` — Koleksi/Produk
- `product.html` — Detail Produk
- `about.html` — Tentang Kami
- `stores.html` — Lokasi Toko
- `promotion.html` — Promo & Journal
- `admin.html` — Panel Admin

## Catatan Penting
- **Gambar:** setiap kolom gambar punya tombol **⬆ Upload** untuk memasukkan foto dari komputer
  (otomatis diperkecil), atau bisa juga tempel link URL. Kosongkan untuk pakai placeholder.
- **Slideshow Homepage:** di menu **Homepage → Gambar Slideshow Hero**, tambahkan beberapa gambar.
  Gambar akan berjalan otomatis di bagian atas website. Kecepatan gantinya bisa diatur (dalam detik).
- **Penyimpanan data:** perubahan admin kini tersimpan di **database MySQL (server)**,
  bukan lagi di browser. Jadi **satu data berlaku untuk semua pengunjung** —
  siapa pun yang membuka website melihat isi yang sama.
  Gunakan tombol **Backup Data** untuk menyimpan salinan JSON, dan **Restore Data** untuk memulihkannya.
- **Gambar** di-upload ke folder `uploads/` di server (bukan disimpan di database),
  sehingga database tetap ringan. Jika OSS diaktifkan (lihat bawah), gambar
  disimpan di cloud dan database hanya menyimpan URL-nya.
- **Setup server (XAMPP):** lihat **`SETUP-XAMPP.md`** untuk langkah lengkap menjalankan
  Apache + MySQL dan meletakkan folder di `htdocs`.

## Penyimpanan Gambar di Alibaba Cloud OSS (opsional)
Secara default gambar disimpan lokal di folder `uploads/`. Untuk menyimpannya di
**Alibaba Cloud OSS** (lebih tahan banting & mudah di-CDN), aktifkan lewat
environment variable. **Tidak perlu** ubah frontend — URL gambar otomatis
mengarah ke OSS.

**Langkah:**
1. Di konsol Alibaba Cloud OSS, buat bucket dan set **ACL = Public Read**
   (karena ini foto website yang memang dilihat semua pengunjung).
2. Buat **RAM user** dengan izin minimal `oss:PutObject` ke bucket tersebut,
   lalu catat **AccessKey ID** & **AccessKey Secret**.
3. Set environment variable di server (contoh lengkap ada di **`api/.env.example`**):
   - `SMT_OSS_ENABLED=1`
   - `SMT_OSS_ACCESS_KEY_ID` / `SMT_OSS_ACCESS_KEY_SECRET`
   - `SMT_OSS_BUCKET` (nama bucket)
   - `SMT_OSS_ENDPOINT` (mis. `oss-ap-southeast-5.aliyuncs.com`, tanpa `https://`)
   - `SMT_OSS_PREFIX` (opsional, default `uploads`)
   - `SMT_OSS_BASE_URL` (opsional, bila pakai domain/CDN kustom)

**Catatan keamanan:**
- AccessKey Secret hanya dipakai **di server** untuk menandatangani upload;
  tidak pernah dikirim ke browser.
- Karena bucket **public-read**, URL tampilan bersifat **permanen** dan **tidak**
  memakai parameter `Signature`/`Expires`/`OSSAccessKeyId`. Parameter itu hanya
  relevan untuk bucket privat (akses dibatasi waktu), bukan untuk foto publik.
- Jika upload ke OSS gagal, sistem **tidak** diam-diam menyimpan lokal — admin
  mendapat pesan error agar masalah kredensial/koneksi langsung ketahuan.

---
Dibuat dengan Claude Code untuk Departemen PDCA — Serba Mulia Group.
