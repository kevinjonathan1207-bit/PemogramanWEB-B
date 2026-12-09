-- =====================================================================
-- Migrasi Pertemuan 14 - Laporan PDF (FPDF)
-- File      : database/laporan_pdf.sql
-- Pemakaian : Jalankan di phpMyAdmin (tab SQL / Import) pada database
--             db_ppdb_smk yang SUDAH ADA. Data lama TIDAK dihapus.
-- Urutan    : migration_p12_foto.sql -> database/manajemen_user.sql -> file ini.
-- Catatan   : Jalankan SATU KALI (dijalankan ulang akan error
--             "Duplicate column name 'nilai_rata_rata'").
-- =====================================================================

USE db_ppdb_smk;

-- Nilai rata-rata rapor calon siswa (0.00 - 100.00), ditampilkan di Laporan PDF Pendaftar
ALTER TABLE siswa ADD COLUMN nilai_rata_rata DECIMAL(5,2) NULL AFTER asal_sekolah;

-- Data contoh: nilai rata-rata rapor Budi (sesuai berkas rapor contoh)
UPDATE siswa SET nilai_rata_rata = 87.40 WHERE nisn = '0101234567';
