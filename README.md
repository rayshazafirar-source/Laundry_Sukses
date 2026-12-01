# Laundry Sukses

Website admin untuk mengelola usaha laundry: pelanggan, karyawan, layanan (kiloan & satuan),
pesanan, pembayaran, dan laporan. Tugas Proyek Basis Data Fase 4, Kelompok 1.

## Teknologi
- PHP native + PDO (driver `pdo_pgsql`)
- PostgreSQL
- Bootstrap 5
- XAMPP (Apache)

## Struktur folder
```
Laundry_Sukses/
├── index.php              Dashboard
├── assets/css/style.css   Tampilan
├── config/                Koneksi database
├── includes/functions.php Fungsi bantu
├── layouts/               Header (sidebar) & footer
├── pelanggan/             Data pelanggan
├── karyawan/              Data karyawan
├── layanan/               Data layanan kiloan & satuan
├── pesanan/               Daftar, buat baru, detail pesanan
├── pembayaran/            Catat pembayaran
├── laporan/               Laporan
└── database/              File SQL
```

## Cara menjalankan
1. Salin folder `Laundry_Sukses` ke `C:\xampp\htdocs\`.
2. Di PostgreSQL (misal lewat DBeaver), buat database bernama `laundry baru`, lalu jalankan berurutan:
   1. `database/01_create_tabel.sql` (membuat 8 tabel)
   2. `database/02_insert_data.sql` (data contoh)
   3. `database/03_query.sql` (query laporan, opsional)
3. Salin `config/database.example.php` menjadi `config/database.php`,
   lalu isi `$password` dengan password PostgreSQL kamu.
4. Pastikan ekstensi `pdo_pgsql` aktif di `php.ini` XAMPP.
5. Nyalakan Apache di XAMPP, buka http://localhost/Laundry_Sukses/

> `config/database.php` sengaja tidak di-upload ke GitHub karena berisi password.
