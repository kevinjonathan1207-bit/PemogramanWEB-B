-- =====================================================================
-- LaundryCrafty - Sistem Manajemen Usaha Laundry
-- File  : database.sql
-- Import: phpMyAdmin > Import > pilih file ini > Go
-- Akun  : admin / password123  (role admin)
--         kasir / password123  (role kasir)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS db_laundrycrafty CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_laundrycrafty;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `transaksi`;
DROP TABLE IF EXISTS `layanan`;
DROP TABLE IF EXISTS `pelanggan`;
DROP TABLE IF EXISTS `user`;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Tabel: user
-- ---------------------------------------------------------------------
CREATE TABLE `user` (
    `id_user`    INT NOT NULL AUTO_INCREMENT,
    `username`   VARCHAR(50) NOT NULL,
    `password`   VARCHAR(255) NOT NULL,
    `role`       ENUM('admin','kasir') NOT NULL DEFAULT 'kasir',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_user`),
    UNIQUE KEY `uk_user_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabel: pelanggan
-- ---------------------------------------------------------------------
CREATE TABLE `pelanggan` (
    `id_pelanggan` INT NOT NULL AUTO_INCREMENT,
    `nama`         VARCHAR(100) NOT NULL,
    `alamat`       TEXT NOT NULL,
    `no_hp`        VARCHAR(20) NOT NULL,
    `created_at`   TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_pelanggan`),
    KEY `idx_pelanggan_nama` (`nama`),
    KEY `idx_pelanggan_no_hp` (`no_hp`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabel: layanan
-- ---------------------------------------------------------------------
CREATE TABLE `layanan` (
    `id_layanan`   INT NOT NULL AUTO_INCREMENT,
    `nama_layanan` VARCHAR(100) NOT NULL,
    `harga_per_kg` DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (`id_layanan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabel: transaksi
-- ---------------------------------------------------------------------
CREATE TABLE `transaksi` (
    `id_transaksi`    INT NOT NULL AUTO_INCREMENT,
    `id_pelanggan`    INT NOT NULL,
    `id_layanan`      INT NOT NULL,
    `tanggal_masuk`   DATE NOT NULL,
    `tanggal_selesai` DATE NOT NULL,
    `berat`           DECIMAL(6,2) NOT NULL,
    `total_harga`     DECIMAL(12,2) NOT NULL,
    `status`          ENUM('Proses','Selesai','Sudah Diambil') NOT NULL DEFAULT 'Proses',
    `created_at`      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id_transaksi`),
    KEY `idx_transaksi_tanggal_masuk` (`tanggal_masuk`),
    KEY `idx_transaksi_status` (`status`),
    CONSTRAINT `fk_transaksi_pelanggan` FOREIGN KEY (`id_pelanggan`)
        REFERENCES `pelanggan` (`id_pelanggan`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_transaksi_layanan` FOREIGN KEY (`id_layanan`)
        REFERENCES `layanan` (`id_layanan`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA AWAL (SEED)
-- =====================================================================

-- Password kedua akun: password123 (hash bcrypt dari password_hash() PHP)
INSERT INTO `user` (`id_user`, `username`, `password`, `role`) VALUES
(1, 'admin', '$2y$10$bFqOUPVpq7pB2nehseRFPeBxhPV3nDi0wBfxMnSXpL8hKoJhKTeJa', 'admin'),
(2, 'kasir', '$2y$10$bFqOUPVpq7pB2nehseRFPeBxhPV3nDi0wBfxMnSXpL8hKoJhKTeJa', 'kasir');

INSERT INTO `layanan` (`id_layanan`, `nama_layanan`, `harga_per_kg`) VALUES
(1, 'Cuci Kering', 6000.00),
(2, 'Cuci Setrika', 8000.00),
(3, 'Express', 12000.00);

INSERT INTO `pelanggan` (`id_pelanggan`, `nama`, `alamat`, `no_hp`) VALUES
(1, 'Budi Santoso', 'Jl. Melati No. 12, RT 03/RW 05, Kelurahan Sukamaju', '081234567890'),
(2, 'Siti Aminah', 'Perumahan Griya Asri Blok C-7', '085712345678'),
(3, 'Andi Pratama', 'Jl. Kenanga Gg. Mawar No. 4', '089612345678');

-- Tanggal transaksi dibuat relatif terhadap tanggal import agar
-- dashboard, grafik, dan laporan langsung terisi:
--   #1 hari ini                         -> Proses
--   #2 minggu ini (maks. 2 hari lalu)   -> Selesai
--   #3 bulan ini  (maks. 12 hari lalu)  -> Sudah Diambil
--   #4 4 hari lalu (masuk grafik 7 hari)-> Sudah Diambil
INSERT INTO `transaksi`
(`id_transaksi`, `id_pelanggan`, `id_layanan`, `tanggal_masuk`, `tanggal_selesai`, `berat`, `total_harga`, `status`) VALUES
(1, 1, 2,
    CURDATE(),
    DATE_ADD(CURDATE(), INTERVAL 2 DAY),
    3.50, 28000.00, 'Proses'),
(2, 2, 1,
    GREATEST(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY)),
    DATE_ADD(GREATEST(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY)), INTERVAL 2 DAY),
    5.00, 30000.00, 'Selesai'),
(3, 3, 3,
    GREATEST(DATE_SUB(CURDATE(), INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY), DATE_SUB(CURDATE(), INTERVAL 12 DAY)),
    DATE_ADD(GREATEST(DATE_SUB(CURDATE(), INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY), DATE_SUB(CURDATE(), INTERVAL 12 DAY)), INTERVAL 1 DAY),
    2.00, 24000.00, 'Sudah Diambil'),
(4, 1, 2,
    DATE_SUB(CURDATE(), INTERVAL 4 DAY),
    DATE_SUB(CURDATE(), INTERVAL 2 DAY),
    4.25, 34000.00, 'Sudah Diambil');
