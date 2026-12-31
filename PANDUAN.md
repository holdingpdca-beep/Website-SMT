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
  sehingga database tetap ringan.
- **Setup server (XAMPP):** lihat **`SETUP-XAMPP.md`** untuk langkah lengkap menjalankan
  Apache + MySQL dan meletakkan folder di `htdocs`.

---
Dibuat dengan Claude Code untuk Departemen PDCA — Serba Mulia Group.
