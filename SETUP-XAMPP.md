# Panduan Menjalankan di XAMPP (Backend + Database)

Website SMT Jewelry kini punya **backend PHP + database MySQL**.
Semua data (produk, promo, toko, dll) tersimpan di **satu database** sehingga
perubahan dari admin langsung terlihat oleh **semua pengunjung** — tidak lagi
hanya di browser sendiri.

---

## 1. Syarat
- **XAMPP** sudah terpasang (sudah ada di `C:\xampp`).
- Jalankan **XAMPP Control Panel**, lalu klik **Start** pada:
  - **Apache**  ✅
  - **MySQL**   ✅

> Keduanya harus menyala. Kalau MySQL mati, website akan menampilkan pesan
> "Gagal konek MySQL".

---

## 2. Letakkan Folder di htdocs
Agar PHP bisa berjalan, folder website harus berada di dalam **htdocs** XAMPP.

1. **Copy** seluruh folder `Website` ini ke:
   ```
   C:\xampp\htdocs\
   ```
2. (Opsional) Ganti nama foldernya menjadi `smt` supaya alamatnya pendek:
   ```
   C:\xampp\htdocs\smt
   ```

> ⚠️ Membuka file `index.html` dengan klik dua kali (alamat `file:///...`)
> **tidak akan jalan** karena PHP tidak aktif. Harus lewat `http://localhost/...`.

---

## 3. Buka Website
Buka browser, lalu akses:

| Halaman | Alamat |
|---------|--------|
| Website publik | `http://localhost/smt/` |
| Panel admin    | `http://localhost/smt/admin.html` |

Saat pertama kali dibuka, database **`smt_jewelry`** beserta tabelnya akan
**dibuat otomatis** dan diisi data awal. Tidak perlu import SQL manual.

---

## 4. Login Admin
- Password default: **`admin123`**
- Ganti lewat menu **Pengaturan → Ganti Password Admin**.

> Password admin disimpan ter-enkripsi (hash) di database dan **tidak pernah**
> ikut terkirim ke halaman publik.

---

## 5. Gambar
- Setiap kolom gambar punya tombol **⬆ Upload**. File gambar otomatis
  diperkecil lalu disimpan sebagai file di folder **`uploads/`**.
- Database tetap ringan karena hanya menyimpan nama file, bukan isi gambarnya.

---

## 6. Melihat / Backup Database
- Buka **phpMyAdmin**: `http://localhost/phpmyadmin`
- Pilih database **`smt_jewelry`**:
  - Tabel **`site_content`** → berisi seluruh konten website (format JSON).
  - Tabel **`site_settings`** → berisi password admin (hash).
- Backup bisa lewat tab **Export** di phpMyAdmin, atau lewat tombol
  **Backup Data (JSON)** di dashboard admin.

---

## 7. Agar Bisa Diakses Komputer Lain (Jaringan Kantor)
Di komputer yang menjalankan XAMPP, cari **IP Address** (mis. `192.168.1.10`).
Komputer lain di jaringan yang sama bisa membuka:
```
http://192.168.1.10/smt/
```
> Pastikan Firewall Windows mengizinkan Apache (port 80).

---

## Ganti Pengaturan Database (opsional)
Bila user/password MySQL Anda berbeda dari default, ubah di:
```
api/config.php
```
Bagian:
```php
define('DB_USER', 'root');
define('DB_PASS', '');
```

---
Dibuat dengan Claude Code untuk Departemen PDCA — Serba Mulia Group.
