# LaundryCrafty — Sistem Manajemen Usaha Laundry

PHP Native 8.x • MySQL (PDO) • Bootstrap 5.3 • Chart.js • JavaScript vanilla

## Cara Menjalankan (XAMPP)

1. Ekstrak folder `laundrycrafty` ke `C:\xampp\htdocs\laundrycrafty\`.
2. Buka **XAMPP Control Panel**, klik **Start** pada **Apache** dan **MySQL**.
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database.sql` → **Go**.
   (Database `db_laundrycrafty` beserta tabel & data contoh dibuat otomatis.)
4. Buka `http://localhost/laundrycrafty/`.

## Akun Uji Coba

| Username | Password      | Role  |
|----------|---------------|-------|
| admin    | password123   | admin |
| kasir    | password123   | kasir |

## Hak Akses

| Menu       | Admin | Kasir |
|------------|:-----:|:-----:|
| Dashboard  | ✔     | ✔     |
| Pelanggan  | ✔     | ✔     |
| Transaksi  | ✔     | ✔ (input, ubah status, cetak nota) |
| Hapus transaksi | ✔ | ✘ |
| Layanan    | ✔     | ✘     |
| Laporan    | ✔     | ✘     |

## Catatan

- Koneksi database diatur di `config/database.php` (host `127.0.0.1`, port `3306`, user `root`, password kosong).
- Nama, alamat, dan telepon usaha untuk nota/laporan diatur di `config/app.php` (`APP_ADDRESS`, `APP_PHONE`).
- Bootstrap, Bootstrap Icons, dan Chart.js dimuat via CDN, jadi tampilan & grafik membutuhkan koneksi internet.
- Login dikunci 5 menit setelah 5 kali gagal (per alamat IP).
- Data transaksi contoh memakai tanggal relatif terhadap hari import, jadi dashboard dan laporan langsung terisi.
