-- =====================================================================
-- Sistem PPDB Online SMK Nusantara
-- File      : database.sql
-- Deskripsi : Struktur database + data awal (seed)
-- Catatan   : Import lewat phpMyAdmin (tab Import) atau MySQL CLI.
--             Password semua akun contoh: password123
-- PERHATIAN : Import ulang file ini akan MENGHAPUS & membuat ulang
--             seluruh tabel di database db_ppdb_smk.
-- =====================================================================
--
-- ---------------------------------------------------------------------
-- MIGRASI PERTEMUAN 12 (untuk database LAMA yang sudah berisi data)
-- ---------------------------------------------------------------------
-- Jika database db_ppdb_smk sudah pernah di-import sebelumnya dan Anda
-- TIDAK ingin menghapus data lama, JANGAN import file ini. Cukup jalankan
-- perintah berikut di tab SQL phpMyAdmin (atau import file
-- migration_p12_foto.sql):
--
--   USE db_ppdb_smk;
--   ALTER TABLE siswa ADD COLUMN foto VARCHAR(200) NULL AFTER no_hp;
--   UPDATE siswa SET foto = 'contoh_budi_3x4.jpg' WHERE nisn = '0101234567';
--
-- (Baris UPDATE opsional: hanya untuk menghubungkan foto contoh Budi.)
--
-- ---------------------------------------------------------------------
-- MIGRASI PERTEMUAN 13 (Manajemen Pengguna, Multi-Role, Log Aktivitas)
-- ---------------------------------------------------------------------
-- Untuk database LAMA yang tidak ingin dihapus datanya, jalankan file
-- database/manajemen_user.sql di phpMyAdmin (setelah migrasi P12 di atas).
-- File ini (database.sql) sudah berisi struktur terbaru secara lengkap.
--
-- ---------------------------------------------------------------------
-- MIGRASI PERTEMUAN 14 (Laporan PDF - kolom nilai rata-rata rapor)
-- ---------------------------------------------------------------------
-- Untuk database LAMA, jalankan file database/laporan_pdf.sql.
-- ---------------------------------------------------------------------

CREATE DATABASE IF NOT EXISTS db_ppdb_smk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_ppdb_smk;

SET NAMES utf8mb4;
SET time_zone = '+07:00';
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS riwayat_status;
DROP TABLE IF EXISTS berkas;
DROP TABLE IF EXISTS pendaftaran;
DROP TABLE IF EXISTS jurusan;
DROP TABLE IF EXISTS siswa;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. Tabel users (akun login: admin, panitia, verifikator, siswa)
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin','panitia','verifikator','siswa') NOT NULL DEFAULT 'siswa',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_users_email (email),
    KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. Tabel siswa (biodata calon siswa, 1 akun = 1 biodata)
-- ---------------------------------------------------------------------
CREATE TABLE siswa (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    nisn CHAR(10) NOT NULL,
    nama_lengkap VARCHAR(150) NOT NULL,
    jenis_kelamin ENUM('Laki-laki','Perempuan') NOT NULL,
    tempat_lahir VARCHAR(100) NOT NULL,
    tanggal_lahir DATE NOT NULL,
    alamat TEXT NOT NULL,
    asal_sekolah VARCHAR(150) NOT NULL,
    nilai_rata_rata DECIMAL(5,2) NULL,
    no_hp VARCHAR(20) NOT NULL,
    foto VARCHAR(200) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_siswa_user (user_id),
    UNIQUE KEY uk_siswa_nisn (nisn),
    CONSTRAINT fk_siswa_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. Tabel jurusan (program keahlian & kuota)
-- ---------------------------------------------------------------------
CREATE TABLE jurusan (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kode VARCHAR(10) NOT NULL,
    nama_jurusan VARCHAR(100) NOT NULL,
    deskripsi TEXT NULL,
    kuota INT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uk_jurusan_kode (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. Tabel pendaftaran (1 siswa = 1 pendaftaran)
-- ---------------------------------------------------------------------
CREATE TABLE pendaftaran (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    no_pendaftaran VARCHAR(20) NOT NULL,
    siswa_id INT UNSIGNED NOT NULL,
    jurusan_id INT UNSIGNED NOT NULL,
    status_verifikasi ENUM('Menunggu','Diverifikasi','Ditolak') NOT NULL DEFAULT 'Menunggu',
    hasil_seleksi ENUM('Belum Ditentukan','Diterima','Ditolak') NOT NULL DEFAULT 'Belum Ditentukan',
    catatan_admin TEXT NULL,
    tanggal_daftar DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_pendaftaran_no (no_pendaftaran),
    UNIQUE KEY uk_pendaftaran_siswa (siswa_id),
    KEY idx_pendaftaran_jurusan (jurusan_id),
    KEY idx_pendaftaran_status (status_verifikasi, hasil_seleksi),
    CONSTRAINT fk_pendaftaran_siswa FOREIGN KEY (siswa_id) REFERENCES siswa (id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pendaftaran_jurusan FOREIGN KEY (jurusan_id) REFERENCES jurusan (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. Tabel berkas (dokumen persyaratan, 1 jenis per pendaftaran)
-- ---------------------------------------------------------------------
CREATE TABLE berkas (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pendaftaran_id INT UNSIGNED NOT NULL,
    jenis_berkas ENUM('Kartu Keluarga','Akta Kelahiran','Rapor','Pas Foto') NOT NULL,
    nama_file VARCHAR(255) NOT NULL,
    path_file VARCHAR(255) NOT NULL,
    ukuran_file INT UNSIGNED NOT NULL DEFAULT 0,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uk_berkas_jenis (pendaftaran_id, jenis_berkas),
    CONSTRAINT fk_berkas_pendaftaran FOREIGN KEY (pendaftaran_id) REFERENCES pendaftaran (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. Tabel riwayat_status (timeline perubahan status pendaftaran)
-- ---------------------------------------------------------------------
CREATE TABLE riwayat_status (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pendaftaran_id INT UNSIGNED NOT NULL,
    status VARCHAR(50) NOT NULL,
    keterangan TEXT NULL,
    dibuat_oleh VARCHAR(100) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_riwayat_pendaftaran (pendaftaran_id),
    CONSTRAINT fk_riwayat_pendaftaran FOREIGN KEY (pendaftaran_id) REFERENCES pendaftaran (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. Tabel activity_logs (log aktivitas penting seluruh pengguna)
--    user_id bertipe INT UNSIGNED agar sama dengan users.id (syarat FK).
--    Jika akun dihapus, user_id menjadi NULL (log tetap tersimpan).
-- ---------------------------------------------------------------------
CREATE TABLE activity_logs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    aksi VARCHAR(100) NOT NULL,
    keterangan TEXT NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_logs_user (user_id),
    KEY idx_logs_aksi (aksi),
    KEY idx_logs_created (created_at),
    CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA AWAL (SEED)
-- Hash bcrypt di bawah = password_hash('password123', PASSWORD_BCRYPT)
-- =====================================================================

INSERT INTO users (id, nama, email, password, role, created_at, updated_at) VALUES
(1, 'Administrator PPDB', 'admin@smknusantara.sch.id', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'admin', '2026-11-01 08:00:00', '2026-11-01 08:00:00'),
(2, 'Budi Santoso', 'budi@siswa.com', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'siswa', '2026-11-19 19:30:00', '2026-11-19 19:30:00'),
(3, 'Siti Aminah', 'siti@siswa.com', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'siswa', '2026-11-22 20:10:00', '2026-11-22 20:10:00'),
(4, 'Panitia PPDB', 'panitia@smknusantara.sch.id', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'panitia', '2026-11-02 08:00:00', '2026-11-02 08:00:00'),
(5, 'Verifikator Berkas', 'verifikator@smknusantara.sch.id', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'verifikator', '2026-11-02 08:05:00', '2026-11-02 08:05:00');

INSERT INTO siswa (id, user_id, nisn, nama_lengkap, jenis_kelamin, tempat_lahir, tanggal_lahir, alamat, asal_sekolah, nilai_rata_rata, no_hp, foto, updated_at) VALUES
(1, 2, '0101234567', 'Budi Santoso', 'Laki-laki', 'Bandung', '2010-05-14', 'Jl. Merdeka No. 10, RT 02/RW 05, Kel. Citarum, Kec. Bandung Wetan, Kota Bandung', 'SMP Negeri 1 Bandung', 87.40, '081234567890', 'contoh_budi_3x4.jpg', '2026-11-20 09:00:00');

INSERT INTO jurusan (id, kode, nama_jurusan, deskripsi, kuota, is_active) VALUES
(1, 'RPL', 'Rekayasa Perangkat Lunak', 'Mempelajari pemrograman, pengembangan aplikasi web & mobile, basis data, serta rekayasa perangkat lunak.', 36, 1),
(2, 'TKJ', 'Teknik Komputer dan Jaringan', 'Mempelajari perakitan komputer, instalasi & administrasi jaringan, server, serta keamanan jaringan.', 36, 1),
(3, 'AKL', 'Akuntansi dan Keuangan Lembaga', 'Mempelajari siklus akuntansi, perpajakan, komputer akuntansi, dan pengelolaan keuangan lembaga.', 32, 1),
(4, 'TBG', 'Tata Boga', 'Mempelajari pengolahan makanan, pastry & bakery, manajemen dapur, dan kewirausahaan kuliner.', 30, 1),
(5, 'TKR', 'Teknik Kendaraan Ringan', 'Mempelajari perawatan & perbaikan mesin, sasis, kelistrikan, dan sistem kendaraan ringan.', 32, 1);

INSERT INTO pendaftaran (id, no_pendaftaran, siswa_id, jurusan_id, status_verifikasi, hasil_seleksi, catatan_admin, tanggal_daftar) VALUES
(1, 'PPDB-2026-0001', 1, 1, 'Diverifikasi', 'Belum Ditentukan', 'Biodata dan seluruh berkas lengkap serta valid.', '2026-11-20 09:15:00');

INSERT INTO berkas (pendaftaran_id, jenis_berkas, nama_file, path_file, ukuran_file, uploaded_at) VALUES
(1, 'Kartu Keluarga', 'KK_Budi_Santoso.pdf', 'storage/berkas/contoh_budi_kartu-keluarga.pdf', 953, '2026-11-20 09:20:00'),
(1, 'Akta Kelahiran', 'Akta_Budi_Santoso.pdf', 'storage/berkas/contoh_budi_akta-kelahiran.pdf', 953, '2026-11-20 09:21:00'),
(1, 'Rapor', 'Rapor_SMP_Budi_Santoso.pdf', 'storage/berkas/contoh_budi_rapor.pdf', 1047, '2026-11-20 09:22:00'),
(1, 'Pas Foto', 'Pas_Foto_Budi.png', 'storage/berkas/contoh_budi_pas-foto.png', 2474, '2026-11-20 09:23:00');

INSERT INTO riwayat_status (pendaftaran_id, status, keterangan, dibuat_oleh, created_at) VALUES
(1, 'Pendaftaran Dibuat', 'Pendaftaran dikirim untuk jurusan Rekayasa Perangkat Lunak (RPL).', 'Budi Santoso', '2026-11-20 09:15:00'),
(1, 'Verifikasi: Diverifikasi', 'Biodata dan seluruh berkas lengkap serta valid.', 'Verifikator Berkas', '2026-11-21 10:30:00');

INSERT INTO activity_logs (user_id, aksi, keterangan, ip_address, created_at) VALUES
(1, 'Tambah Pengguna', 'Menambahkan pengguna #4 Panitia PPDB (panitia@smknusantara.sch.id) dengan role panitia.', '127.0.0.1', '2026-11-02 08:00:00'),
(1, 'Tambah Pengguna', 'Menambahkan pengguna #5 Verifikator Berkas (verifikator@smknusantara.sch.id) dengan role verifikator.', '127.0.0.1', '2026-11-02 08:05:00'),
(2, 'Registrasi Akun', 'Registrasi akun calon siswa budi@siswa.com.', '127.0.0.1', '2026-11-19 19:30:00'),
(2, 'Pendaftaran Jurusan', 'Mendaftar dengan nomor PPDB-2026-0001 ke jurusan Rekayasa Perangkat Lunak (RPL).', '127.0.0.1', '2026-11-20 09:15:00'),
(5, 'Login', 'Login berhasil sebagai Verifikator.', '127.0.0.1', '2026-11-21 10:25:00'),
(5, 'Ubah Status Verifikasi', 'PPDB-2026-0001 (Budi Santoso): Menunggu → Diverifikasi. Catatan: Biodata dan seluruh berkas lengkap serta valid.', '127.0.0.1', '2026-11-21 10:30:00'),
(3, 'Registrasi Akun', 'Registrasi akun calon siswa siti@siswa.com.', '127.0.0.1', '2026-11-22 20:10:00');
