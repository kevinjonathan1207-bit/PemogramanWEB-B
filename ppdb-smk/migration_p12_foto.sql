-- =====================================================================
-- Migrasi Pertemuan 12 - Fitur Upload Pas Foto 3x4
-- Jalankan di phpMyAdmin (tab SQL / Import) pada database yang SUDAH ADA.
-- Aman: tidak menghapus data lama. Jalankan SATU KALI saja
-- (jika dijalankan dua kali akan muncul error "Duplicate column name 'foto'").
-- =====================================================================

USE db_ppdb_smk;

ALTER TABLE siswa ADD COLUMN foto VARCHAR(200) NULL AFTER no_hp;

-- Opsional: hubungkan foto contoh (file images/contoh_budi_3x4.jpg) ke data demo Budi
UPDATE siswa SET foto = 'contoh_budi_3x4.jpg' WHERE nisn = '0101234567';
