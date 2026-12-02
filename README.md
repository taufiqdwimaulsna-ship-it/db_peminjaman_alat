# Sistem Peminjaman Alat Laboratorium RPL (RPL-WEB-INV)

**SMK PGRI 2 Ponorogo**

![PHP 8.3](https://img.shields.io/badge/PHP-8.3%20Native-777BB4?style=flat-square&logo=php&logoColor=white)
![MariaDB PDO](https://img.shields.io/badge/Database-MariaDB%20%2F%20MySQL%20(PDO)-003545?style=flat-square&logo=mariadb&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Styling-Tailwind%20CSS%20CDN-06B6D4?style=flat-square&logo=tailwindcss&logoColor=white)
![JsBarcode](https://img.shields.io/badge/Barcode-JsBarcode%203.11.6-0F766E?style=flat-square)
![html2pdf.js](https://img.shields.io/badge/Export%20PDF-html2pdf.js%200.10.1-E11D48?style=flat-square)

**Sistem Peminjaman Alat Laboratorium RPL (RPL-WEB-INV)** adalah aplikasi web manajemen inventaris dan sirkulasi peminjaman perangkat praktik Laboratorium Rekayasa Perangkat Lunak (RPL) di **SMK PGRI 2 Ponorogo**. Aplikasi ini dibangun menggunakan **PHP 8.3 Native** dengan **PDO (MySQL/MariaDB)** serta terintegrasi langsung dengan objek database `db_peminjaman_alat` (View, Function, Stored Procedure, dan Trigger) untuk menjaga konsistensi stok, kuota peminjaman, perhitungan denda otomatis, serta pencatatan log aktivitas.

---

## Fitur Utama

### 1. Hak Akses Berbasis Role (RBAC) & Registrasi Mandiri
- **Admin (`role: admin`):**
  - Dashboard KPI ringkasan inventaris (`v_inventaris_alat`), pengajuan menunggu, peminjaman terlambat, akumulasi denda, serta 10 log aktivitas terbaru.
  - Manajemen Users (tambah, ubah, toggle status `aktif`/`nonaktif`, reset password SHA-256, dan hapus user).
  - Manajemen Kategori alat (dengan penanganan relasi `ON DELETE RESTRICT`).
  - Manajemen Alat & Inventaris berbasis `v_inventaris_alat`, tambah alat baru/restok cepat lewat scan barcode, cetak label barcode A4, cetak & export PDF struk transaksi, riwayat `log_aktivitas`, laporan transaksi (`v_laporan_peminjaman`), serta **Backup & Restore Database**.
- **Petugas (`role: petugas`):**
  - Dashboard operasional untuk memantau antrean pengajuan, peminjaman aktif, dan daftar peminjaman terlambat beserta estimasi denda berjalan (`fn_hitung_denda`).
  - Persetujuan & penolakan peminjaman (`sp_setujui_peminjaman` dan `sp_tolak_peminjaman`) lengkap dengan pesan detail sisa stok.
  - Pemrosesan pengembalian alat (`sp_proses_pengembalian`) dengan kalkulasi otomatis keterlambatan dan denda serta tautan cetak struk langsung.
  - Akses lihat inventaris (`v_inventaris_alat`), cetak label barcode A4, cetak/export PDF struk transaksi, dan laporan peminjaman.
- **Peminjam (`role: peminjam`):**
  - Registrasi mandiri melalui `register.php` dengan penguncian server-side `role = 'peminjam'` dan `status = 'aktif'` serta pencatatan otomatis ke `log_aktivitas`.
  - Dashboard indikator kuota aktif (`fn_pinjam_aktif`, batas maksimal 3 transaksi `menunggu`/`disetujui`) dan peringatan jatuh tempo/keterlambatan.
  - Katalog alat tersedia (`stok_tersedia > 0`) dengan tampilan barcode `CODE128` dan *live search* real-time.
  - Form pengajuan peminjaman (`sp_ajukan_peminjaman`) dengan validasi stok berlapis di frontend (HTML/JS) dan backend (PHP) agar jumlah pinjaman tidak melebihi stok tersedia maupun kuota aktif.
  - Riwayat peminjaman pribadi lengkap dengan badge status, alasan penolakan, serta rincian denda.

### 2. Barcode Produk & Scan Pintar
- **Barcode Otomatis (`CODE128`):** Dirender menggunakan **JsBarcode** di daftar inventaris, katalog, modal tambah/edit/restok, cetak label, dan struk transaksi; jika kolom `barcode` dikosongkan saat tambah alat baru, trigger `trg_alat_bi_barcode` otomatis mengisinya sama dengan `kode_alat`.
- **Scan Cepat Multimetode (`admin/alat.php` & `pages/api_scan_alat.php`):**
  - Mendukung **Barcode Scanner USB**, pemindaian langsung via **Kamera Web (`html5-qrcode`)**, serta **Upload Gambar Barcode** (`html5-qrcode` `scanFile`).
  - Jika barcode ditemukan di database, sistem membuka modal **Restok Cepat**; jika belum terdaftar, sistem langsung membuka modal **Tambah Alat Baru** dengan saran kode alat otomatis.
- **Cetak Label Barcode A4 (`pages/cetak_barcode.php`):**
  - Mendukung mode **Satuan** (jumlah salinan label dibatasi maksimal sesuai `stok_tersedia`) dan mode **Massal** (checklist alat + filter kategori, alat bersisa stok `0` dinonaktifkan).
  - Tata letak A4 portrait 3 kolom (`grid-cols-3`) dengan `break-inside-avoid` / `page-break-inside: avoid` serta aturan `@media print` hitam di atas putih.

### 3. Cetak Struk & Export PDF (Khusus Admin & Petugas)
- Halaman `pages/cetak_struk.php` membatasi akses secara ketat melalui `require_role(['admin', 'petugas'])` sehingga role `peminjam` diblokir di UI maupun sisi server.
- Mendukung pilihan ukuran kertas **Thermal 80mm** (default), **Thermal 58mm**, dan **A5**.
- Judul dinamis menyesuaikan status (`STRUK BUKTI PEMINJAMAN` atau `STRUK BUKTI PENGEMBALIAN`), lengkap dengan rincian keterlambatan, tarif denda (`Rp 2.000 / hari / unit`), total denda, serta barcode nomor transaksi (`TRX-xxxx`).
- Mendukung cetak langsung (`window.print()`) dan export ke file PDF melalui **html2pdf.js** (parameter `?download=pdf`).

### 4. Backup & Restore Database (Khusus Admin)
- Halaman `pages/backup_restore.php` mendeteksi otomatis binary `mysqldump.exe` dan `mysql.exe` pada instalasi XAMPP Windows (`C:\xampp\mysql\bin\`, `C:\xampp2\mysql\bin\`, atau `PATH` sistem).
- **Backup Penuh:** Menghasilkan unduhan file `.sql` berisi struktur tabel, data, View, Function, Stored Procedure, dan Trigger (`--routines --triggers --single-transaction --add-drop-table`).
- **Restore Aman:** Mengunggah file `.sql` (maksimal 10 MB) dengan konfirmasi eksplisit serta mencatat riwayat `BACKUP DATABASE` dan `RESTORE DATABASE` ke tabel `log_aktivitas`.

### 5. Desain Eye-Comfort & Keamanan Aplikasi
- **Tema Eye-Comfort:** Menggunakan palet rendah-silau *Soft Warm Paper* (`#F2F4F2` / `#FAFBF9`) pada Mode Siang dan *Warm Charcoal* (`#121619` / `#1B2126`) pada Mode Malam dengan aksen *Calm Teal* (`#0F766E` / `#0D9488`), tipografi `Plus Jakarta Sans` & `JetBrains Mono`, serta penyimpanan preferensi tema di `localStorage`.
- **Keamanan Berlapis:** Seluruh query menggunakan PDO *Prepared Statements* (`ATTR_EMULATE_PREPARES => false`), validasi token CSRF pada seluruh form `POST`, proteksi RBAC di setiap halaman, `session_regenerate_id(true)` saat login, verifikasi hash SHA-256 (`hash_equals`), sanitasi HTML (`e()` / `htmlspecialchars`), `$stmt->closeCursor()` setelah pemanggilan Stored Procedure, serta pengecekan stok berlapis.

---

## Arsitektur Database (`db_peminjaman_alat`)

Seluruh logika inti transaksi memanfaatkan objek database eksisting yang didefinisikan pada `db_peminjaman_alat.sql`:

| Kategori | Nama Objek | Keterangan Singkat |
| :--- | :--- | :--- |
| **Tabel (6)** | `users` | Akun pengguna (`admin`, `petugas`, `peminjam`), password SHA-256, `no_telp`, dan `status` (`aktif`/`nonaktif`). |
| | `kategori` | Pengelompokan kategori alat laboratorium (`nama_kategori` unik). |
| | `alat` | Master inventaris alat (`kode_alat` & `barcode` unik, `stok`, `kondisi`, `keterangan`). |
| | `peminjaman` | Data pengajuan dan transaksi peminjaman (`menunggu`, `disetujui`, `ditolak`, `dikembalikan`). |
| | `pengembalian` | Data pengembalian alat (`tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`). |
| | `log_aktivitas` | Jejak audit aktivitas sistem dan perubahan status transaksi. |
| **View (2)** | `v_inventaris_alat` | Agregasi stok tersedia, unit sedang dipinjam (`disetujui`), dan total aset per alat. |
| | `v_laporan_peminjaman` | Gabungan data peminjaman, peminjam, alat, kategori, pengembalian, dan denda. |
| **Function (2)** | `fn_hitung_denda` | Menghitung denda keterlambatan (`DATEDIFF` × jumlah unit × Rp 2.000). |
| | `fn_pinjam_aktif` | Menghitung jumlah transaksi aktif (`menunggu` / `disetujui`) per user. |
| **Stored Procedure (4)** | `sp_ajukan_peminjaman` | Mengajukan peminjaman baru dan melempar `SQLSTATE '45000'` jika kuota aktif >= 3. |
| | `sp_setujui_peminjaman` | Menyetujui peminjaman secara transaksional (`FOR UPDATE`) dan mengurangi stok alat. |
| | `sp_tolak_peminjaman` | Mengubah status `menunggu` menjadi `ditolak` beserta catatan penolakan. |
| | `sp_proses_pengembalian` | Mencatat pengembalian secara transaksional serta mengembalikan `hari_terlambat` dan `denda`. |
| **Trigger (5)** | `trg_alat_bi_barcode` | Mengisi otomatis `barcode = kode_alat` saat `INSERT` jika `barcode` dikosongkan. |
| | `trg_alat_bu_cek_stok` | Menolak pembaruan `stok < 0` dengan `SQLSTATE '45000'`. |
| | `trg_peminjaman_ai_log` | Mencatat otomatis `PENGAJUAN PEMINJAMAN` ke `log_aktivitas` setelah `INSERT`. |
| | `trg_peminjaman_au_log` | Mencatat otomatis perubahan status (`STATUS DISETUJUI/DITOLAK/DIKEMBALIKAN`) ke `log_aktivitas`. |
| | `trg_pengembalian_ai` | Memulihkan `alat.stok` dan memperbarui status peminjaman menjadi `dikembalikan`. |

---

## Teknologi yang Digunakan

| Lapisan | Teknologi / Pustaka | Peran dalam Aplikasi |
| :--- | :--- | :--- |
| **Backend** | PHP 8.3 Native | Logika aplikasi, manajemen sesi, RBAC, CSRF, dan endpoint JSON scan barcode. |
| **Database** | MariaDB / MySQL (PDO) | Penyimpanan data relasional, View, Function, Stored Procedure, dan Trigger (`utf8mb4`). |
| **Frontend & Styling** | Tailwind CSS (CDN), Plus Jakarta Sans, JetBrains Mono | Antarmuka responsif dengan Mode Siang/Malam (*Eye-Comfort*) dan layout cetak (`@media print`). |
| **Barcode Generator** | JsBarcode `3.11.6` (CDN) | Render barcode `CODE128` untuk tabel inventaris, label A4, dan struk transaksi. |
| **Barcode Scanner** | html5-qrcode `2.3.8` (CDN) | Pemindaian barcode real-time melalui kamera web dan dekode gambar unggahan (`scanFile`). |
| **Export PDF** | html2pdf.js `0.10.1` (CDN) | Konversi struk transaksi (80mm / 58mm / A5) menjadi file PDF siap unduh. |

---

## Struktur Direktori

```text
db_peminjaman_alat/
├── admin/
│   ├── alat.php                  # CRUD alat, tabel v_inventaris_alat, scan USB/kamera/gambar & restok cepat
│   ├── dashboard.php             # Ringkasan metrik aset, keterlambatan, denda, dan 10 log terbaru
│   ├── kategori.php              # CRUD kategori alat
│   ├── laporan.php               # Laporan peminjaman berbasis v_laporan_peminjaman (Admin)
│   ├── log_aktivitas.php         # Audit log aktivitas dengan filter jenis & paginasi
│   └── users.php                 # CRUD users, toggle status aktif/nonaktif, dan reset sandi
├── config/
│   └── database.php              # Konfigurasi koneksi PDO tunggal (get_pdo())
├── includes/
│   ├── partials/
│   │   └── laporan_view.php      # Komponen bersama filter, statistik, dan cetak laporan
│   ├── auth.php                  # Sesi, deteksi BASE_URL, RBAC, CSRF, flash, badge, dan handler PDOException
│   ├── footer.php                # Inisialisasi JsBarcode, kontrol modal, sidebar responsif, & toggle tema
│   └── header.php                # Konfigurasi Tailwind Eye-Comfort, sidebar dinamis per role, topbar, & flash
├── pages/
│   ├── alat.php                  # Router kompatibilitas manajemen alat (khusus Admin)
│   ├── api_scan_alat.php         # Endpoint JSON pencarian alat berdasarkan barcode/kode (Admin & Petugas)
│   ├── backup_restore.php        # Backup & Restore database via mysqldump/mysql (khusus Admin)
│   ├── cetak_barcode.php         # Cetak label barcode A4 3 kolom mode satuan & massal (Admin & Petugas)
│   ├── cetak_struk.php           # Cetak struk Thermal 80mm/58mm/A5 & export PDF (Admin & Petugas)
│   ├── peminjaman.php            # Daftar transaksi peminjaman & akses cetak struk
│   └── pengembalian.php          # Router kompatibilitas pengembalian alat (Petugas & Admin)
├── peminjam/
│   ├── ajukan.php                # Form pengajuan peminjaman dengan validasi stok frontend & backend
│   ├── dashboard.php             # Indikator kuota aktif (X/3), pinjaman berjalan, & pengingat jatuh tempo
│   ├── katalog.php               # Katalog alat tersedia dengan barcode CODE128 & live search
│   └── riwayat.php               # Riwayat peminjaman pribadi beserta status, catatan, & denda
├── petugas/
│   ├── dashboard.php             # Ringkasan antrean persetujuan, pinjaman aktif, & keterlambatan
│   ├── inventaris.php            # Pantau stok & barcode alat dari v_inventaris_alat
│   ├── laporan.php               # Laporan peminjaman berbasis v_laporan_peminjaman (Petugas)
│   ├── pengembalian.php          # Pemrosesan pengembalian alat & kalkulasi denda (sp_proses_pengembalian)
│   └── persetujuan.php           # Persetujuan & penolakan pengajuan (sp_setujui_peminjaman / sp_tolak_peminjaman)
├── db_peminjaman_alat.sql        # Dump skema lengkap, data awal, view, function, procedure, & trigger
├── index.php                     # Router awal (arahkan ke dashboard sesuai role atau login.php)
├── login.php                     # Halaman masuk SHA-256, akun demo isi-cepat, & tautan ke registrasi
├── logout.php                    # Penghapusan sesi aman (POST + CSRF)
├── register.php                  # Registrasi mandiri akun peminjam (role terkunci 'peminjam')
├── uji_sistem.php                # Skrip CLI verifikasi skema database, HTTP, RBAC, dan alur transaksi
└── README.md                     # Dokumentasi proyek
```

---

## Cara Instalasi & Menjalankan Secara Lokal (XAMPP)

1. **Clone repository** ke folder `htdocs` XAMPP:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/taufiqdwimaulsna-ship-it/db_peminjaman_alat.git
   ```
2. **Nyalakan layanan server lokal:**
   Buka **XAMPP Control Panel**, lalu jalankan modul **Apache** dan **MySQL**.
3. **Buat database dan import skema SQL:**
   - Buka `http://localhost/phpmyadmin`, buat database baru bernama `db_peminjaman_alat`, kemudian import file `db_peminjaman_alat.sql`.
   - Atau jalankan melalui CLI MySQL XAMPP:
     ```bash
     C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS db_peminjaman_alat CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
     C:\xampp\mysql\bin\mysql.exe -u root db_peminjaman_alat < C:\xampp\htdocs\db_peminjaman_alat\db_peminjaman_alat.sql
     ```
4. **Sesuaikan konfigurasi koneksi database** pada file `config/database.php` jika kredensial MySQL lokal Anda berbeda dari bawaan XAMPP:
   ```php
   const DB_HOST = '127.0.0.1';
   const DB_PORT = '3306';
   const DB_NAME = 'db_peminjaman_alat';
   const DB_USER = 'root';
   const DB_PASS = '';
   const DB_CHARSET = 'utf8mb4';
   ```
5. **Jalankan aplikasi di browser:**
   Akses `http://localhost/db_peminjaman_alat/` (atau daftar akun peminjam baru melalui `http://localhost/db_peminjaman_alat/register.php`).

---

## Akun Demo (Testing)

Data akun bawaan yang tersedia pada `db_peminjaman_alat.sql` (dapat diisi otomatis melalui tombol **Gunakan akun** di `login.php`):

| Role | Username | Password | Hak Akses Utama |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin` | `admin123` | Akses penuh: kelola users, kategori, alat, scan/restok barcode, cetak label & struk PDF, log, laporan, serta backup/restore database. |
| **Petugas** | `petugas1` | `petugas123` | Persetujuan/penolakan peminjaman, pemrosesan pengembalian & denda, lihat inventaris, cetak label barcode, cetak/export struk PDF, & laporan. |
| **Peminjam** | `siswa1` | `siswa123` | Katalog alat, pengajuan peminjaman, pantau kuota aktif (sampel bawaan memiliki 3 pengajuan `menunggu`), dan riwayat pribadi. |
| **Peminjam** | `siswa2` | `siswa123` | Katalog alat, pengajuan peminjaman, notifikasi jatuh tempo/terlambat, dan riwayat pribadi. |

---

## Pengembang

- **Nama:** Taufiq Dwi Maulana
- **Kelas / No. Absen:** XII RPL 1 / 31
- **Instansi:** SMK PGRI 2 Ponorogo
- **GitHub:** [https://github.com/taufiqdwimaulsna-ship-it](https://github.com/taufiqdwimaulsna-ship-it)
