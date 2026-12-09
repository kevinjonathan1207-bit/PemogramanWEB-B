-- =====================================================================
-- Migrasi Pertemuan 13 - Manajemen Pengguna, Multi-Role (RBAC), Log Aktivitas
-- File      : database/manajemen_user.sql
-- Pemakaian : Jalankan di phpMyAdmin (tab SQL / Import) pada database
--             db_ppdb_smk yang SUDAH ADA. Data lama TIDAK dihapus.
-- Urutan    : Jika belum, jalankan dulu migration_p12_foto.sql (kolom foto).
-- Catatan   : Jalankan SATU KALI. Bila dijalankan ulang, perintah
--             ADD COLUMN akan error "Duplicate column name 'updated_at'".
--             Jika ingin database bersih dari awal, import database.sql saja.
-- =====================================================================

USE db_ppdb_smk;

-- 1. Perluas pilihan role menjadi 4 role
ALTER TABLE users
    MODIFY role ENUM('admin','panitia','verifikator','siswa') NOT NULL DEFAULT 'siswa';

-- 2. Kolom waktu terakhir data pengguna diubah
ALTER TABLE users
    ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

-- Samakan updated_at akun lama dengan waktu pembuatannya
UPDATE users SET updated_at = created_at;

-- Index untuk filter berdasarkan role
ALTER TABLE users ADD KEY idx_users_role (role);

-- 3. Tabel log aktivitas
--    user_id bertipe INT UNSIGNED agar sama persis dengan users.id (syarat FOREIGN KEY).
CREATE TABLE IF NOT EXISTS activity_logs (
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

-- 4. Akun staf demo (password: password123). INSERT IGNORE = dilewati jika email sudah ada.
INSERT IGNORE INTO users (nama, email, password, role, created_at, updated_at) VALUES
('Panitia PPDB', 'panitia@smknusantara.sch.id', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'panitia', NOW(), NOW()),
('Verifikator Berkas', 'verifikator@smknusantara.sch.id', '$2y$10$/ANN0rH7dSs6yZqyeG1ulO4I6sABnwt/1qN.3g9ZO2PuRg/PG0/Zi', 'verifikator', NOW(), NOW());

-- Catat migrasi ke log aktivitas (oleh admin pertama, jika ada)
INSERT INTO activity_logs (user_id, aksi, keterangan, ip_address)
SELECT id, 'Migrasi Database', 'Migrasi Pertemuan 13: modul manajemen pengguna, multi-role, dan log aktivitas diterapkan.', '127.0.0.1'
FROM users WHERE role = 'admin' ORDER BY id LIMIT 1;
